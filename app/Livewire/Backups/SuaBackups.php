<?php

namespace App\Livewire\Backups;

use App\Models\SuaBackupEvent;
use App\Models\SuaBackupFolio;
use App\Models\User;
use App\Services\Backups\SuaBackupCatalog;
use App\Services\Backups\SuaBackupTrash;
use App\Services\Backups\SuaFileManager;
use App\Services\Backups\SuaUsbDrives;
use App\Services\Backups\SuaUserMatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;
use Throwable;

/**
 * Documentos › Respaldos de SUA, en dos apartados (como Gráficos Generales):
 *
 *  - Respaldos: los equipos de la carpeta compartida (una carpeta por persona) con su último respaldo, peso y acceso; los
 *    respaldos del elegido, un mes a la vez (menú con los meses que tienen respaldos); el resumen y la copia a USB.
 *  - Historial: lo que pasó en la carpeta (SuaBackupMonitor) y las descargas, solo del periodo consultado y, si se elige,
 *    de un usuario.
 *  - Archivos: la carpeta compartida como en el Explorador de Windows (SuaFileManager): se entra a las carpetas, se crean
 *    carpetas y se suben respaldos (también arrastrándolos); mover y eliminar piden contraseña y código del autenticador.
 *
 * La carpeta se vuelve a leer cada «refresh_seconds» mientras la página está abierta.
 */
class SuaBackups extends Component
{
    use WithFileUploads;

    public const SECTIONS = ['respaldos', 'historial'];

    /** Acciones del panel lateral de Archivos */
    public const FILE_ACTIONS = ['carpeta', 'editar', 'mover', 'eliminar'];

    /** Pestañas del panel lateral de una fila (Editar | Mover | Eliminar) */
    public const ROW_ACTIONS = ['editar', 'mover', 'eliminar'];

    /** Cuántas carpetas recuerda Atrás */
    public const TRAIL_CAP = 50;

    /** Valor de la raíz en el menú de destino al mover («» es «sin elegir») */
    public const ROOT_CHOICE = '/';

    /** Tope de movimientos del historial en una consulta (con un periodo más corto se ven todos). */
    public const HISTORY_CAP = 500;

    #[Url(as: 'seccion', history: true)]
    public string $section = 'respaldos';

    /** Equipo elegido (su clave, ver SuaBackupCatalog::machine) */
    #[Url(as: 'equipo', history: true)]
    public string $machine = '';

    /** Año de los respaldos del equipo elegido (AAAA); vacío = el actual */
    #[Url(as: 'anio', history: true)]
    public string $year = '';

    /** Mes de los respaldos del equipo elegido (AAAA-MM); vacío = el actual (o, en otro año, el de su último respaldo) */
    #[Url(as: 'mes', history: true)]
    public string $month = '';

    /** Archivos: carpeta abierta (ruta relativa a la carpeta compartida; vacío = la raíz) */
    #[Url(as: 'carpeta', history: true)]
    public string $folder = '';

    /** Archivos: lo que se está haciendo en el panel lateral (carpeta nueva, mover o eliminar) y sobre qué */
    public ?string $fileAction = null;

    public string $fileTarget = '';

    public string $newFolderName = '';

    /** Carpeta nueva: dentro de cuál se crea (vacío = la carpeta abierta; el icono de agregar de una fila pone esa carpeta) */
    public string $newFolderParent = '';

    /** Editar: el nombre nuevo de la carpeta o del archivo de la fila */
    public string $newName = '';

    /** Carpeta sobre la que se soltaron los archivos (vacío = la carpeta abierta) */
    public string $uploadTarget = '';

    /** Carpetas por las que se pasó (para Atrás), de la más vieja a la más reciente */
    public array $trail = [];

    /** Carpeta a donde se mueve (ROOT_CHOICE = la raíz; vacío = todavía no se elige) */
    public string $moveTo = '';

    /** @var array<int, TemporaryUploadedFile> Respaldos que se suben a la carpeta abierta (del botón o arrastrados) */
    public $uploads = [];

    /** Periodo del historial (AAAA-MM-DD) */
    public string $from = '';

    public string $to = '';

    /** Usuario del historial (nombre de su carpeta); vacío = toda la carpeta */
    public string $historyMachine = '';

    public bool $fresh = false;

    /** Memorias USB detectadas; null mientras se buscan (se buscan después de mostrar la página). */
    public ?array $usbDrives = null;

    /** Respaldo que se va a eliminar (su token) y lo que piden eliminar y reemplazar para confirmar: contraseña y código del autenticador */
    public ?string $deleteToken = null;

    public string $deletePassword = '';

    public string $deleteTwoFactorCode = '';

    /** Respaldo que se va a reemplazar (icono de editar) y el archivo nuevo */
    public ?string $replaceToken = null;

    /** @var TemporaryUploadedFile|null */
    public $replaceFile = null;

    /** Aviso de error (se muestra como en las demás pantallas) y aviso de lo que se hizo */
    public ?string $errorMessage = null;

    public string $errorTitle = 'No se pudo completar la acción';

    public int $errorSeq = 0;

    public ?string $notice = null;

    /** Aviso de la tarjeta Carpeta de SUA (lo que se subió, creó, editó, movió o eliminó ahí) */
    public ?string $folderNotice = null;

    public function mount(): void
    {
        Gate::authorize('access-system-backups');

        $this->section = in_array($this->section, self::SECTIONS, true) ? $this->section : 'respaldos';
        // El historial empieza con esta semana (del lunes a hoy), como el atajo «Esta semana» del periodo
        $today = $this->today();
        $this->from = $today->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
        $this->to = $today->toDateString();
    }

    public function showSection(string $section): void
    {
        $this->section = in_array($section, self::SECTIONS, true) ? $section : 'respaldos';
        $this->closeFileAction();
    }

    /** Archivos: entra a una carpeta (o vuelve a una de la ruta de arriba) */
    public function openFolder(string $path, SuaFileManager $files, bool $remember = true): void
    {
        Gate::authorize('access-system-backups');
        $this->folderNotice = null;
        $this->closeFileAction();
        $previous = $this->folder;
        try {
            $this->folder = $files->clean($path);
            $files->list($this->folder);
        } catch (RuntimeException $exception) {
            $this->folder = '';
            $this->reportFailure($exception->getMessage(), 'No se pudo abrir la carpeta');
        }
        if ($remember && $this->folder !== $previous) {
            $this->trail = array_slice([...$this->trail, $previous], -self::TRAIL_CAP);
        }
    }

    /** Atrás: la carpeta en la que se estaba antes (como en el Explorador de Windows) */
    public function goBack(SuaFileManager $files): void
    {
        if ($this->trail === []) {
            return;
        }
        $previous = (string) array_pop($this->trail);
        $this->openFolder($previous, $files, false);
    }

    /**
     * Ruta escrita en la barra de dirección, como en el Explorador: la completa (\\servidor\SUA\…), empezando con SUA\… o
     * solo lo de adentro. Si no existe, se queda en la carpeta abierta y se avisa.
     */
    public function goTo(string $typed, SuaFileManager $files): void
    {
        Gate::authorize('access-system-backups');
        $path = trim(str_replace('/', '\\', trim($typed)), '\\ ');
        $root = trim(str_replace('/', '\\', $files->root()), '\\');
        $base = basename(str_replace('\\', '/', $root));
        $lower = fn (string $text): string => Str::lower($text);
        foreach ([$root, $base] as $prefix) {
            if ($prefix !== '' && ($lower($path) === $lower($prefix) || str_starts_with($lower($path), $lower($prefix).'\\'))) {
                $path = ltrim(substr($path, strlen($prefix)), '\\');
                break;
            }
        }
        try {
            // Cada parte con su nombre real (en Windows «aluna» abre «ALUNA», pero la ruta se muestra como está)
            $relative = '';
            foreach (explode('/', $files->clean(str_replace('\\', '/', $path))) as $part) {
                if ($part === '') {
                    continue;
                }
                $match = collect($files->list($relative)['folders'])->first(fn (array $item): bool => $lower($item['name']) === $lower($part));
                if ($match === null) {
                    throw new RuntimeException('No existe.');
                }
                $relative = $match['path'];
            }
        } catch (RuntimeException) {
            $this->reportFailure('No se encontró la carpeta '.trim($typed).'. Revisa que esté bien escrita y que sea parte de '.$files->root().'.', 'No se pudo abrir la carpeta');

            return;
        }
        $this->openFolder($relative, $files);
    }

    /** Subir un nivel: la carpeta que contiene a la abierta */
    public function goUp(SuaFileManager $files): void
    {
        if ($this->folder === '') {
            return;
        }
        $this->openFolder($files->parent($this->folder), $files);
    }

    /** Carpeta nueva: en la carpeta abierta o, desde el icono de agregar de una fila, dentro de esa carpeta */
    public function openNewFolder(?string $parent = null, ?SuaFileManager $files = null): void
    {
        Gate::authorize('access-system-backups');
        $this->folderNotice = null;
        $this->closeFileAction();
        if ($parent !== null && $parent !== '') {
            $files ??= app(SuaFileManager::class);
            try {
                $parent = $files->clean($parent);
                $files->list($parent);
            } catch (RuntimeException $exception) {
                $this->fresh = true;
                $this->reportFailure($exception->getMessage(), 'No se pudo crear la carpeta');

                return;
            }
            $this->newFolderParent = $parent;
        }
        $this->fileAction = 'carpeta';
    }

    /** Ir a SUA: la raíz con las carpetas de todos */
    public function goHome(SuaFileManager $files): void
    {
        if ($this->folder !== '') {
            $this->openFolder('', $files);
        }
    }

    public function createFolder(SuaFileManager $files): void
    {
        Gate::authorize('access-system-backups');
        if ($this->fileAction !== 'carpeta') {
            return;
        }
        $this->resetErrorBag('newFolderName');
        try {
            $files->validName($this->newFolderName, 'El nombre de la carpeta');
        } catch (RuntimeException $exception) {
            $this->addError('newFolderName', $exception->getMessage());

            return;
        }
        try {
            $parent = $this->newFolderParent !== '' ? $this->newFolderParent : $this->folder;
            $created = $files->createFolder($parent, $this->newFolderName, auth()->user());
        } catch (RuntimeException $exception) {
            $this->addError('newFolderName', $exception->getMessage());

            return;
        }
        $this->closeFileAction();
        $this->fresh = true;
        $this->folderNotice = 'Se creó la carpeta '.basename($created).' en '.$files->display($parent).'.';
    }

    /** Iconos de editar, mover y eliminar de una fila: el panel lateral con las pestañas Editar | Mover | Eliminar */
    public function openFileAction(string $action, string $path, SuaFileManager $files): void
    {
        Gate::authorize('access-system-backups');
        $this->folderNotice = null;
        $this->closeFileAction();
        if (! in_array($action, self::ROW_ACTIONS, true)) {
            return;
        }
        $failTitle = ['editar' => 'No se pudo cambiar el nombre', 'mover' => 'No se pudo mover', 'eliminar' => 'No se pudo eliminar'][$action];
        try {
            $path = $files->clean($path);
            if ($path === '' || ! collect($files->list($files->parent($path)))->only(['folders', 'files'])->flatten(1)->contains('path', $path)) {
                throw new RuntimeException(basename($path ?: '/').' ya no está en la carpeta. Se volvió a leer.');
            }
        } catch (RuntimeException $exception) {
            $this->fresh = true;
            $this->reportFailure($exception->getMessage(), $failTitle);

            return;
        }
        $this->fileAction = $action;
        $this->fileTarget = $path;
        $this->newName = basename($path);
    }

    public function switchFileAction(string $action): void
    {
        if (! in_array($this->fileAction, self::ROW_ACTIONS, true) || ! in_array($action, self::ROW_ACTIONS, true)) {
            return;
        }
        $this->fileAction = $action;
        $this->resetErrorBag(['newName', 'moveTo', 'deletePassword', 'deleteTwoFactorCode']);
    }

    public function closeFileAction(): void
    {
        $this->fileAction = null;
        $this->fileTarget = '';
        $this->newFolderName = '';
        $this->newFolderParent = '';
        $this->newName = '';
        $this->moveTo = '';
        $this->resetConfirmation();
        $this->resetErrorBag(['newFolderName', 'newName', 'moveTo']);
    }

    /** Editar: cambia el nombre de la carpeta o del archivo sin moverlo; pide contraseña y código, como mover */
    public function renameItem(SuaFileManager $files, TwoFactorAuthenticationProvider $twoFactor): void
    {
        Gate::authorize('access-system-backups');
        if ($this->fileAction !== 'editar' || $this->fileTarget === '') {
            return;
        }
        $this->resetErrorBag(['newName', 'deletePassword', 'deleteTwoFactorCode']);
        try {
            $files->validName($this->newName);
            if (trim($this->newName) === basename($this->fileTarget)) {
                throw new RuntimeException('Es el mismo nombre que ya tiene. Escribe otro.');
            }
        } catch (RuntimeException $exception) {
            $this->addError('newName', $exception->getMessage());

            return;
        }
        if (! $this->confirmIdentity($twoFactor, 'sua-file-rename')) {
            return;
        }
        try {
            $renamed = $files->rename($this->fileTarget, $this->newName, auth()->user());
        } catch (RuntimeException $exception) {
            $this->addError('newName', $exception->getMessage());

            return;
        }
        $old = basename($renamed['from']);
        $this->closeFileAction();
        $this->fresh = true;
        $this->folderNotice = ($renamed['is_dir'] ? 'La carpeta ' : '').$old.' ahora se llama '.$renamed['name'].'.';
    }

    public function moveItem(SuaFileManager $files, TwoFactorAuthenticationProvider $twoFactor): void
    {
        Gate::authorize('access-system-backups');
        if ($this->fileAction !== 'mover' || $this->fileTarget === '') {
            return;
        }
        $this->resetErrorBag(['moveTo', 'deletePassword', 'deleteTwoFactorCode']);
        if ($this->moveTo === '') {
            $this->addError('moveTo', 'Elige a qué carpeta se mueve.');

            return;
        }
        if (! $this->confirmIdentity($twoFactor, 'sua-file-move')) {
            return;
        }
        $destination = $this->moveTo === self::ROOT_CHOICE ? '' : $this->moveTo;
        try {
            $moved = $files->move($this->fileTarget, $destination, auth()->user());
        } catch (RuntimeException $exception) {
            $this->addError('moveTo', $exception->getMessage());

            return;
        }
        $this->closeFileAction();
        $this->fresh = true;
        $this->folderNotice = 'Se movió '.($moved['is_dir'] ? 'la carpeta ' : '').$moved['name'].' a '.$files->display($destination).'.';
    }

    public function trashItem(SuaFileManager $files, TwoFactorAuthenticationProvider $twoFactor): void
    {
        Gate::authorize('access-system-backups');
        if ($this->fileAction !== 'eliminar' || $this->fileTarget === '') {
            return;
        }
        $this->resetErrorBag(['deletePassword', 'deleteTwoFactorCode']);
        if (! $this->confirmIdentity($twoFactor, 'sua-file-delete')) {
            return;
        }
        try {
            $moved = $files->moveToTrash($this->fileTarget, auth()->user());
        } catch (RuntimeException $exception) {
            $this->closeFileAction();
            $this->fresh = true;
            $this->reportFailure($exception->getMessage(), 'No se pudo eliminar');

            return;
        }
        $this->closeFileAction();
        $this->fresh = true;
        $this->folderNotice = 'Se movió '.($moved['is_dir'] ? 'la carpeta '.$moved['name'].', con todo lo que tenía,' : $moved['name']).' a la papelera de la carpeta de SUA ('.$moved['to'].'). Se puede recuperar desde ahí.';
    }

    /** Respaldos subidos (con el botón o arrastrados a la tabla): se guardan en la carpeta abierta en cuanto terminan de subir */
    public function updatedUploads(SuaFileManager $files): void
    {
        Gate::authorize('access-system-backups');
        $this->folderNotice = null;
        $uploads = array_values(array_filter(is_array($this->uploads) ? $this->uploads : [$this->uploads]));
        $this->uploads = [];
        // Soltados sobre una carpeta de la tabla: van a esa carpeta; si no, a la abierta
        $target = $this->uploadTarget !== '' ? $this->uploadTarget : $this->folder;
        $this->uploadTarget = '';
        if ($uploads === []) {
            return;
        }

        $saved = [];
        $failed = [];
        foreach ($uploads as $upload) {
            $name = $upload instanceof TemporaryUploadedFile ? (string) $upload->getClientOriginalName() : '';
            try {
                if (! $upload instanceof TemporaryUploadedFile || ! $upload->isValid()) {
                    throw new RuntimeException('No se pudo subir. Vuelve a intentarlo.');
                }
                if ((int) $upload->getSize() > $this->uploadLimit()) {
                    throw new RuntimeException('Pesa más de lo que permite el servidor ('.$this->bytesText($this->uploadLimit()).').');
                }
                $saved[] = $files->upload($target, (string) $upload->getRealPath(), $name, auth()->user());
            } catch (RuntimeException $exception) {
                $failed[] = ($name !== '' ? $name.': ' : '').$exception->getMessage();
            } finally {
                if ($upload instanceof TemporaryUploadedFile) {
                    @unlink((string) $upload->getRealPath());
                }
            }
        }

        $this->fresh = true;
        if ($saved !== []) {
            $renamed = collect($saved)->where('renamed', true)->pluck('name');
            $this->folderNotice = (count($saved) === 1 ? 'Se subió '.$saved[0]['name'] : 'Se subieron '.count($saved).' archivos')
                .' a '.$files->display($target).'.'
                .($renamed->isNotEmpty() ? ' Ya había otro con el mismo nombre, así que se guardó como '.$renamed->implode(', ').'.' : '');
        }
        if ($failed !== []) {
            $this->reportFailure(implode(' ', $failed), count($failed) === 1 ? 'No se pudo subir un archivo' : 'No se pudieron subir '.count($failed).' archivos');
        }
    }

    public function selectMachine(string $key): void
    {
        $this->machine = $key;
        $this->year = '';
        $this->month = '';
    }

    /** Al cambiar de año se abre su mes más reciente (en el año actual, el mes actual) */
    public function updatedYear(): void
    {
        $this->month = '';
    }

    public function updatedFrom(): void
    {
        $this->from = $this->validDate($this->from, $this->today()->startOfWeek(Carbon::MONDAY)->toDateString());
    }

    public function updatedTo(): void
    {
        $this->to = $this->validDate($this->to, $this->today()->toDateString());
    }

    /** «Consultar historial»: el periodo queda en orden (si «Desde» es posterior a «Hasta», se intercambian). */
    public function consultHistory(): void
    {
        $this->updatedFrom();
        $this->updatedTo();
        if ($this->from > $this->to) {
            [$this->from, $this->to] = [$this->to, $this->from];
        }
    }

    /** Revisión automática mientras la página está abierta: vuelve a leer la carpeta compartida y las memorias USB. */
    public function poll(SuaUsbDrives $drives): void
    {
        $this->fresh = true;
        if ($this->usbDrives !== null) {
            $this->usbDrives = $drives->detect(true);
        }
    }

    /**
     * Icono de eliminar: pide contraseña y código del autenticador, como «Eliminar» en Gestión de Respaldos. El diálogo se abre
     * aunque la persona no tenga la autenticación en dos pasos: así ve cómo es y, dentro, el aviso con el enlace a su perfil.
     */
    public function openDelete(string $token, SuaBackupCatalog $catalog): void
    {
        if (! $this->openDialog($token, $catalog, 'No se pudo eliminar')) {
            return;
        }
        $this->replaceToken = null;
        $this->deleteToken = $token;
    }

    public function closeDelete(): void
    {
        $this->deleteToken = null;
        $this->resetConfirmation();
    }

    public function deleteBackup(TwoFactorAuthenticationProvider $twoFactor, SuaBackupTrash $trash): void
    {
        Gate::authorize('access-system-backups');
        if ($this->deleteToken === null) {
            return;
        }
        $this->resetErrorBag(['deletePassword', 'deleteTwoFactorCode']);
        if (! $this->confirmIdentity($twoFactor, 'sua-backup-delete')) {
            return;
        }

        try {
            $moved = $trash->moveToTrash($this->deleteToken, auth()->user());
        } catch (RuntimeException $exception) {
            $this->closeDelete();
            $this->reportFailure($exception->getMessage(), 'No se pudo eliminar');

            return;
        }
        $this->closeDelete();
        $this->fresh = true;
        $this->notice = 'Se movió '.$moved['name'].' a la papelera de la carpeta de SUA ('.$moved['to'].'). Se puede recuperar desde ahí.';
    }

    /** Pestañas del panel lateral del respaldo (Editar | Eliminar): el mismo archivo, sin borrar lo que ya se escribió. */
    public function switchFileTab(string $tab): void
    {
        $token = $this->replaceToken ?? $this->deleteToken;
        if ($token === null) {
            return;
        }
        $this->replaceToken = $tab === 'editar' ? $token : null;
        $this->deleteToken = $tab === 'editar' ? null : $token;
        $this->resetErrorBag(['replaceFile', 'deletePassword', 'deleteTwoFactorCode']);
    }

    /** Icono de editar: reemplaza el archivo de la fila por otro que se sube; el anterior va a la papelera. */
    public function openReplace(string $token, SuaBackupCatalog $catalog): void
    {
        if (! $this->openDialog($token, $catalog, 'No se pudo reemplazar')) {
            return;
        }
        $this->deleteToken = null;
        $this->replaceToken = $token;
    }

    public function closeReplace(): void
    {
        $this->replaceToken = null;
        $this->resetConfirmation();
    }

    public function replaceBackup(TwoFactorAuthenticationProvider $twoFactor, SuaBackupTrash $trash, SuaBackupCatalog $catalog): void
    {
        Gate::authorize('access-system-backups');
        if ($this->replaceToken === null) {
            return;
        }
        $this->resetErrorBag(['replaceFile', 'deletePassword', 'deleteTwoFactorCode']);
        try {
            $current = basename($catalog->resolveDownload($this->replaceToken));
        } catch (RuntimeException $exception) {
            $this->closeReplace();
            $this->reportFailure($exception->getMessage(), 'No se pudo reemplazar');

            return;
        }

        // El nuevo debe ser del mismo tipo que el que reemplaza (un .TBK por otro .TBK) y caber en el límite del servidor
        $extension = Str::lower(pathinfo($current, PATHINFO_EXTENSION));
        $this->validate([
            'replaceFile' => ['required', 'file', 'max:'.max(1, intdiv($this->uploadLimit(), 1024))],
        ], [
            'replaceFile.required' => 'Elige el archivo nuevo.',
            'replaceFile.file' => 'No se pudo subir el archivo. Vuelve a elegirlo.',
            'replaceFile.max' => 'El archivo pesa más de lo que permite el servidor ('.$this->bytesText($this->uploadLimit()).').',
        ]);
        $uploadedName = (string) $this->replaceFile->getClientOriginalName();
        if (Str::lower(pathinfo($uploadedName, PATHINFO_EXTENSION)) !== $extension) {
            $this->addError('replaceFile', $extension !== '' ? 'Debe ser un archivo .'.Str::upper($extension).', como el que reemplaza.' : 'Debe ser un archivo sin extensión, como el que reemplaza.');

            return;
        }
        if (! $this->confirmIdentity($twoFactor, 'sua-backup-replace')) {
            return;
        }

        try {
            $replaced = $trash->replace($this->replaceToken, (string) $this->replaceFile->getRealPath(), $uploadedName, auth()->user());
        } catch (RuntimeException $exception) {
            $this->closeReplace();
            $this->reportFailure($exception->getMessage(), 'No se pudo reemplazar');

            return;
        }
        $this->closeReplace();
        $this->fresh = true;
        $this->notice = 'Se reemplazó '.$replaced['name'].'. El anterior está en la papelera de la carpeta de SUA ('.$replaced['to'].'). Se puede recuperar desde ahí.';
    }

    /** Lo más que se puede subir: lo que permita el servidor PHP (el menor entre upload_max_filesize y post_max_size). */
    private function uploadLimit(): int
    {
        $limits = collect([ini_get('upload_max_filesize'), ini_get('post_max_size')])
            ->map(fn ($value): int => $this->iniBytes((string) $value))
            ->filter(fn (int $bytes): bool => $bytes > 0);

        return (int) ($limits->min() ?? 0) ?: 2 * 1024 * 1024 * 1024;
    }

    private function iniBytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (Str::lower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function bytesText(int $bytes): string
    {
        return $bytes >= 1024 ** 3 ? round($bytes / 1024 ** 3, 1).' GB' : round($bytes / 1024 ** 2).' MB';
    }

    private function hasTwoFactor(): bool
    {
        $user = auth()->user();

        return $user !== null && filled($user->two_factor_secret) && filled($user->two_factor_confirmed_at);
    }

    private function openDialog(string $token, SuaBackupCatalog $catalog, string $failureTitle): bool
    {
        Gate::authorize('access-system-backups');
        $this->notice = null;
        try {
            $catalog->resolveDownload($token);
        } catch (RuntimeException $exception) {
            $this->reportFailure($exception->getMessage(), $failureTitle);

            return false;
        }
        $this->resetConfirmation();

        return true;
    }

    private function resetConfirmation(): void
    {
        $this->deletePassword = '';
        $this->deleteTwoFactorCode = '';
        $this->replaceFile = null;
        $this->resetErrorBag(['replaceFile', 'deletePassword', 'deleteTwoFactorCode']);
    }

    /** Contraseña y código del autenticador (con límite de intentos). Sin dos pasos activos no se confirma nada. */
    private function confirmIdentity(TwoFactorAuthenticationProvider $twoFactor, string $action): bool
    {
        if (! $this->hasTwoFactor()) {
            $this->addError('deleteTwoFactorCode', 'Primero activa y confirma la autenticación en dos pasos en tu perfil.');

            return false;
        }
        $this->validate([
            'deletePassword' => ['required', 'string'],
            'deleteTwoFactorCode' => ['required', 'digits:6'],
        ], [
            'deletePassword.required' => 'Escribe tu contraseña.',
            'deleteTwoFactorCode.required' => 'Escribe el código de tu autenticador.',
            'deleteTwoFactorCode.digits' => 'El código debe tener 6 dígitos.',
        ]);

        $user = auth()->user();
        $rateKey = $action.':'.($user?->getAuthIdentifier() ?? request()->ip());
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $this->addError('deleteTwoFactorCode', 'Demasiados intentos. Espera '.RateLimiter::availableIn($rateKey).' segundos.');

            return false;
        }
        RateLimiter::hit($rateKey, 60);

        if ($user === null || ! Hash::check($this->deletePassword, (string) $user->password)) {
            $this->addError('deletePassword', 'La contraseña no es correcta.');

            return false;
        }
        try {
            $validCode = $twoFactor->verify(decrypt($user->two_factor_secret), $this->deleteTwoFactorCode);
        } catch (Throwable) {
            $validCode = false;
        }
        if (! $validCode) {
            $this->addError('deleteTwoFactorCode', 'El código del autenticador no es correcto.');

            return false;
        }
        RateLimiter::clear($rateKey);

        return true;
    }

    private function reportFailure(string $message, string $title = 'No se pudo completar la acción'): void
    {
        $this->errorTitle = $title;
        $this->errorMessage = $message;
        $this->errorSeq++;
    }

    public function loadUsb(SuaUsbDrives $drives): void
    {
        $this->usbDrives = $drives->detect(true);
    }

    public function render(SuaBackupCatalog $catalog)
    {
        // Al entrar a otra carpeta no se vuelve a leer toda la carpeta compartida (se usa la lectura guardada); solo después de
        // subir, crear, editar, mover o eliminar ($fresh), porque eso cambia lo que muestra la tabla de usuarios
        $data = $catalog->catalog($this->fresh);
        // Los sueltos de una lectura guardada antes de que tuvieran descarga llegan sin token: se completa aquí
        $data['loose'] = collect($data['loose'] ?? [])->map(fn (array $file): array => $file + ['folder' => '', 'token' => $catalog->token($file['name'])])->all();
        $this->fresh = false;
        $machines = $data['machines'];
        $current = collect($machines)->firstWhere('key', $this->machine) ?? ($machines[0] ?? null);
        if ($current !== null) {
            $this->machine = $current['key'];
        }

        // Año y mes: por omisión los actuales; los menús llevan los años y meses con respaldos (y el actual, aunque
        // todavía no tenga) para navegar hacia atrás
        $today = $this->today();
        $currentYear = $today->format('Y');
        $currentMonth = $today->format('Y-m');
        $byMonth = collect($current['backups'] ?? [])
            ->groupBy(fn (array $backup): string => substr($backup['date'], 0, 7))
            ->map(fn ($backups): int => $backups->count());
        if ($this->year === '' && preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            $this->year = substr($this->month, 0, 4);
        }
        $years = $byMonth->keys()->map(fn (string $month): string => substr($month, 0, 4))->push($currentYear)->unique()->sortDesc()->values()
            ->map(fn (string $year): array => ['value' => $year, 'count' => (int) $byMonth->filter(fn (int $count, string $month): bool => str_starts_with($month, $year.'-'))->sum()]);
        if (! $years->contains('value', $this->year)) {
            $this->year = $currentYear;
        }
        $months = $byMonth->filter(fn (int $count, string $month): bool => str_starts_with($month, $this->year.'-'));
        if ($this->year === $currentYear && ! $months->has($currentMonth)) {
            $months->put($currentMonth, 0);
        }
        $months = $months->sortKeysDesc()->map(fn (int $count, string $month): array => ['value' => $month, 'count' => $count])->values();
        if (! $months->contains('value', $this->month)) {
            $this->month = $this->year === $currentYear ? $currentMonth : (string) ($months->first()['value'] ?? '');
        }
        $monthBackups = collect($current['backups'] ?? [])->filter(fn (array $backup): bool => $this->month !== '' && str_starts_with($backup['date'], $this->month))->values()->all();

        return view('livewire.backups.sua-backups', [
            'connected' => $data['connected'],
            'root' => $data['root'],
            'scannedAt' => $data['scanned_at'],
            'machines' => $machines,
            // Áreas que hay en la carpeta compartida (también las que todavía no tienen personas)
            'areas' => collect($data['areas'] ?? [])->unique()->values()->all(),
            'current' => $current,
            'years' => $years->all(),
            'months' => $months->all(),
            'monthBackups' => $monthBackups,
            'owners' => $this->owners($machines),
            // El respaldo a eliminar puede ser del usuario elegido o uno suelto en la raíz
            'pendingDelete' => $this->deleteToken !== null ? collect($current['backups'] ?? [])->merge($data['loose'])->firstWhere('token', $this->deleteToken) : null,
            'pendingReplace' => $this->replaceToken !== null ? collect($current['backups'] ?? [])->merge($data['loose'])->firstWhere('token', $this->replaceToken) : null,
            'twoFactorReady' => $this->hasTwoFactor(),
            'uploadLimitText' => $this->bytesText($this->uploadLimit()),
            'uploadLimitBytes' => $this->uploadLimit(),
            'staleMonths' => max(1, (int) config('sua-backups.stale_months', 1)),
            'readEvery' => max(30, (int) config('sua-backups.refresh_seconds', 120)),
            'usbEnabled' => (bool) config('sua-backups.usb.enabled', true),
            'usbFolder' => (string) config('sua-backups.usb.folder', 'RESPALDOS SUA'),
            'loose' => $data['loose'],
            'lastFolio' => SuaBackupFolio::query()->max('folio'),
            'watchEnabled' => (bool) config('sua-backups.watch.enabled'),
            'renameEnabled' => (bool) config('sua-backups.watch.rename', true),
            'timezone' => $this->timezone(),
        ] + ($this->section === 'historial' ? $this->history($machines) : [])
          + ($this->section === 'respaldos' ? $this->browser($data['connected']) : []))->layout('layouts.app');
    }

    /**
     * Archivos: lo que hay en la carpeta abierta, la ruta para regresar y, al mover, las carpetas a donde se puede mover. Si la
     * carpeta ya no está (alguien la movió o la borró), se abre la más cercana que siga.
     */
    private function browser(bool $connected): array
    {
        $files = app(SuaFileManager::class);
        $listing = ['path' => '', 'folders' => [], 'files' => []];
        if ($connected) {
            $folder = $this->folder;
            for (;;) {
                try {
                    $listing = $files->list($folder);
                    break;
                } catch (RuntimeException $exception) {
                    if ($folder === '') {
                        $this->reportFailure($exception->getMessage(), 'No se pudo abrir la carpeta');
                        break;
                    }
                    if ($this->errorMessage === null) {
                        $this->reportFailure($exception->getMessage(), 'La carpeta ya no está');
                    }
                    $folder = $files->parent($folder);
                }
            }
            $this->folder = $listing['path'];
        }

        $crumbs = [['path' => '', 'name' => basename(str_replace('\\', '/', $files->root())) ?: 'SUA']];
        $walked = '';
        foreach ($listing['path'] === '' ? [] : explode('/', $listing['path']) as $part) {
            $walked = $walked === '' ? $part : $walked.'/'.$part;
            $crumbs[] = ['path' => $walked, 'name' => $part];
        }

        $target = null;
        if ($this->fileTarget !== '' && in_array($this->fileAction, self::ROW_ACTIONS, true)) {
            $target = collect($listing['folders'])->map(fn (array $item): array => $item + ['is_dir' => true])
                ->merge(collect($listing['files'])->map(fn (array $item): array => $item + ['is_dir' => false]))
                ->firstWhere('path', $this->fileTarget);
            if ($target === null) {
                $this->closeFileAction();
            }
        }
        $destinations = [];
        if ($target !== null && $this->fileAction === 'mover') {
            $parent = $files->parent($target['path']);
            $lower = fn (string $path): string => Str::lower($path);
            $destinations = collect($files->folders())
                ->reject(fn (string $path): bool => $lower($path) === $lower($parent)
                    || ($target['is_dir'] && ($lower($path) === $lower($target['path']) || str_starts_with($lower($path), $lower($target['path']).'/'))))
                ->map(fn (string $path): array => ['value' => $path, 'label' => str_replace('/', '\\', $path)])
                ->values();
            if ($parent !== '') {
                $destinations->prepend(['value' => self::ROOT_CHOICE, 'label' => 'Raíz de la carpeta compartida']);
            }
            $destinations = $destinations->all();
        }

        return [
            'browse' => $listing,
            'crumbs' => $crumbs,
            'fileItem' => $target,
            'moveOptions' => $destinations,
            'blockedExtensions' => SuaFileManager::BLOCKED_EXTENSIONS,
            'folderPath' => $files->display($listing['path']),
            'newFolderPath' => $files->display($this->newFolderParent !== '' ? $this->newFolderParent : $listing['path']),
        ];
    }

    /** Lo que se anotó como de una persona: «NOMINAS/AXEL…», «CONTABILIDAD/AXEL…» o, de antes de las áreas, «AXEL…» */
    private function ownersOf(string $person): array
    {
        $catalog = app(SuaBackupCatalog::class);

        return SuaBackupEvent::query()->where('machine', '!=', '')->distinct()->pluck('machine')
            ->filter(fn (string $machine): bool => Str::lower($catalog->personOf($machine)) === Str::lower($person))
            ->push($person)->unique()->values()->all();
    }

    /** Movimientos del periodo consultado (y del usuario elegido), del más reciente al más antiguo, con su resumen. */
    private function history(array $machines): array
    {
        $zone = $this->timezone();
        $appZone = (string) config('app.timezone');
        $start = Carbon::parse($this->from, $zone)->startOfDay()->timezone($appZone);
        $end = Carbon::parse($this->to, $zone)->endOfDay()->timezone($appZone);
        $query = SuaBackupEvent::query()
            ->whereBetween('occurred_at', [$start, $end])
            // La persona elegida, con o sin área (lo anotado antes de NOMINAS y CONTABILIDAD quedó solo con el nombre)
            ->when($this->historyMachine !== '', fn ($query) => $query->whereIn('machine', $this->ownersOf($this->historyMachine)));

        $counts = (clone $query)->selectRaw('type, COUNT(*) AS total')->groupBy('type')->pluck('total', 'type')->map(fn ($total): int => (int) $total);
        $events = (clone $query)->with('user:id,name,last_name')
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->limit(self::HISTORY_CAP)
            ->get();

        $count = fn (array $types): int => (int) $counts->only($types)->sum();
        $summary = collect([
            ['Movimientos', (int) $counts->sum()],
            ['Renombrados con folio', $count([SuaBackupEvent::RENAMED])],
            ['Respaldos nuevos', $count([SuaBackupEvent::ADDED])],
            ['Archivos sustituidos', $count([SuaBackupEvent::CHANGED])],
            ['Ya no están', $count([SuaBackupEvent::MISSING, SuaBackupEvent::FOLDER_MISSING])],
            ['Descargas', $count([SuaBackupEvent::DOWNLOADED])],
            ['Subidos desde el CRM', $count([SuaBackupEvent::UPLOADED])],
            ['Nombres cambiados desde el CRM', $count([SuaBackupEvent::NAME_CHANGED])],
            ['Avisos de acceso', $count([SuaBackupEvent::DENIED, SuaBackupEvent::OFFLINE, SuaBackupEvent::RENAME_FAILED])],
        ])->sortBy(fn (array $row): string => Str::lower(Str::ascii($row[0])))->values()->all();

        // Usuarios para el filtro: los de la carpeta y los que ya solo están en el historial (su carpeta se borró), por su
        // nombre (sin el área), con el área a un lado si la tiene
        $catalog = app(SuaBackupCatalog::class);
        $areaOf = collect($machines)->mapWithKeys(fn (array $item): array => [$item['name'] => $item['area'] ?? null]);
        $people = collect(array_column($machines, 'name'))
            ->merge(SuaBackupEvent::query()->where('machine', '!=', '')->distinct()->pluck('machine')->map(fn (string $machine): string => $catalog->personOf($machine)))
            ->filter()->unique()->sort(fn (string $a, string $b): int => strnatcasecmp($a, $b))->values();
        $peopleOptions = collect([['value' => '', 'label' => 'Toda la carpeta']])
            ->merge($people->map(fn (string $name): array => ['value' => $name, 'label' => $name.($areaOf[$name] ?? null ? ' · '.$areaOf[$name] : '')]))
            ->all();

        return [
            'history' => $events,
            'historyTotal' => (int) $counts->sum(),
            'historySummary' => $summary,
            'historyPeople' => $peopleOptions,
            'historyCap' => self::HISTORY_CAP,
        ];
    }

    /**
     * Cuenta del CRM de cada carpeta, buscada por el nombre (la carpeta se llama como la persona), con qué tanto se
     * parecen. Si se parece lo suficiente y es una sola cuenta, su foto (la que subió o su ilustración por defecto); si
     * no, la ilustración por defecto según el nombre de la carpeta, como en el CRM.
     *
     * @return array<string, array{avatar: string, score: int, account: ?string, assigned: bool, ties: list<string>}>
     */
    private function owners(array $machines): array
    {
        if ($machines === []) {
            return [];
        }
        $matcher = app(SuaUserMatcher::class);
        $users = User::query()->get();
        $owners = [];
        foreach ($machines as $machine) {
            $match = $matcher->match($machine['name'], $users);
            $owners[$machine['name']] = [
                'avatar' => $match['user'] !== null
                    ? $match['user']->avatarUrl()
                    : (new User)->forceFill(['id' => crc32($machine['name']) % 1000, 'name' => $machine['name']])->defaultAvatarUrl(),
                'score' => $match['score'],
                'account' => $match['best'] !== null ? $matcher->accountName($match['best']) : null,
                'assigned' => $match['user'] !== null,
                'ties' => $match['ties'],
            ];
        }

        return $owners;
    }

    private function validDate(string $value, string $fallback): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return $fallback;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $value)->toDateString() === $value ? $value : $fallback;
        } catch (Throwable) {
            return $fallback;
        }
    }

    private function today(): Carbon
    {
        return now($this->timezone())->startOfDay();
    }

    private function timezone(): string
    {
        return (string) config('time-control.timezone', 'America/Mexico_City');
    }
}
