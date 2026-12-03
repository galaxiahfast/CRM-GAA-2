<?php

namespace Tests\Feature;

use App\Livewire\Customer\DetalleCliente;
use App\Models\Customer;
use App\Models\CustomerFile;
use App\Models\Role;
use App\Models\Service;
use App\Models\SubService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** «Declaraciones cargadas» del detalle del cliente: lista del año por mes, con ruta, reemplazar, eliminar y agregar. */
class CustomerDeclarationsListTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Customer $customer;

    private SubService $subService;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $role = Role::create(['role' => 'Administrador', 'permission_profile' => Role::PROFILE_ADMINISTRATOR]);
        $this->user = User::create(['name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'decl@test.mx', 'password' => Hash::make('secret123'), 'role_id' => $role->id]);
        $this->customer = Customer::create(['name' => 'Cliente', 'rfc' => 'TEST123456789', 'created_by' => $this->user->id]);
        $service = Service::create(['service' => 'Impuestos Federales']);
        $this->subService = SubService::create(['sub_service' => 'Pago provisional', 'service_id' => $service->id, 'unique_key' => 'subservice_TEST_decl']);
    }

    private function file(int $month, int $declarationType, int $fileType, ?int $customerId = null): CustomerFile
    {
        $path = 'pdfs/2026/TEST123456789/ImpuestosFederales/'.uniqid().'.pdf';
        Storage::disk('public')->put($path, '%PDF-1.4 prueba');

        return CustomerFile::create([
            'customer_id' => $customerId ?? $this->customer->id,
            'user_id' => $this->user->id,
            'sub_service_id' => $this->subService->id,
            'file_path' => $path,
            'original_name' => "declaracion-{$month}.pdf",
            'file_type' => $fileType,
            'declaration_type' => $declarationType,
            'upload_period' => Carbon::create(2026, $month, 10),
        ]);
    }

    private function detail()
    {
        return Livewire::actingAs($this->user)
            ->test(DetalleCliente::class, ['customer' => $this->customer->id])
            ->set('selectedYear', 2026)
            ->set('selectedMonth', 3);
    }

    public function test_it_lists_every_month_of_the_year_with_the_server_path(): void
    {
        $march = $this->file(3, 1, 1);
        $this->file(5, 1, 0);
        $missing = $this->file(5, 1, 1);
        Storage::disk('public')->delete($missing->file_path);

        $component = $this->detail();
        $months = $component->instance()->uploadedDeclarations();

        $this->assertSame([5, 3], array_column($months, 'month'));
        $this->assertSame(1, $months[0]['missing']);
        $this->assertSame('storage/app/public/'.$march->file_path, $months[1]['files'][0]['server_path']);

        // En la página solo van los 12 meses; los archivos aparecen en el panel del mes
        $component->assertSee('Declaraciones cargadas')
            ->assertSee('3 archivos')
            ->assertDontSee('storage/app/public/'.$march->file_path)
            ->call('openDeclarations', 3)
            ->assertSet('declarationsMonth', 3)
            ->assertSee('storage/app/public/'.$march->file_path)
            ->assertSee('por '.$this->user->fresh()->name)
            ->call('openDeclarations', 5)
            ->assertSee('No está en el servidor')
            ->call('openDeclarations', 11)
            ->assertSee('Aún no hay PDF cargados')
            ->call('closeDeclarations')
            ->assertSet('declarationsMonth', null);
    }

    public function test_replacing_keeps_the_record_and_swaps_the_file(): void
    {
        $file = $this->file(4, 1, 1);
        $oldPath = $file->file_path;

        $this->detail()
            ->set('replacementPdf', UploadedFile::fake()->create('nuevo.pdf', 100, 'application/pdf'))
            ->call('replaceDeclaration', $file->id)
            ->assertSet('typeMessage', 'success')
            ->assertSet('successMessage', 'PDF reemplazado')
            ->assertDispatched('customer-files-changed');

        $file->refresh();
        $this->assertSame('nuevo.pdf', $file->original_name);
        $this->assertNotSame($oldPath, $file->file_path);
        $this->assertStringStartsWith('pdfs/2026/TEST123456789/ImpuestosFederales/', $file->file_path);
        Storage::disk('public')->assertExists($file->file_path);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_replacing_with_something_that_is_not_a_pdf_is_reported_and_changes_nothing(): void
    {
        $file = $this->file(4, 1, 1);

        $this->detail()
            ->set('replacementPdf', UploadedFile::fake()->create('foto.png', 100, 'image/png'))
            ->call('replaceDeclaration', $file->id)
            ->assertSet('typeMessage', 'alert')
            ->assertSet('successMessage', 'El archivo debe ser un PDF');

        $this->assertSame($file->file_path, $file->fresh()->file_path);

        $this->detail()->call('replacementUploadFailed')->assertSet('typeMessage', 'error');
    }

    public function test_deleting_removes_the_file_and_respects_the_complementary_order(): void
    {
        $acuse = $this->file(6, 0, 1);
        $comprobante = $this->file(6, 0, 0);

        // El acuse complementario no se borra mientras exista su comprobante del mismo mes
        $this->detail()->call('deleteDeclaration', $acuse->id)->assertSet('typeMessage', 'alert');
        $this->assertDatabaseHas('customer_files', ['id' => $acuse->id]);

        $this->detail()->call('deleteDeclaration', $comprobante->id)->assertSet('successMessage', 'PDF eliminado');
        $this->assertDatabaseMissing('customer_files', ['id' => $comprobante->id]);
        Storage::disk('public')->assertMissing($comprobante->file_path);

        $this->detail()->call('deleteDeclaration', $acuse->id)->assertSet('successMessage', 'PDF eliminado');
        $this->assertDatabaseMissing('customer_files', ['id' => $acuse->id]);
    }

    public function test_files_of_another_customer_cannot_be_touched(): void
    {
        $other = Customer::create(['name' => 'Otro', 'rfc' => 'OTRO123456789', 'created_by' => $this->user->id]);
        $foreign = $this->file(2, 1, 1, $other->id);

        $this->detail()->call('deleteDeclaration', $foreign->id)->assertSet('typeMessage', 'error');
        $this->detail()
            ->set('replacementPdf', UploadedFile::fake()->create('nuevo.pdf', 100, 'application/pdf'))
            ->call('replaceDeclaration', $foreign->id)
            ->assertSet('typeMessage', 'error');

        $this->assertDatabaseHas('customer_files', ['id' => $foreign->id, 'original_name' => 'declaracion-2.pdf']);
        Storage::disk('public')->assertExists($foreign->file_path);
    }

    public function test_add_moves_the_detail_to_that_month(): void
    {
        $this->detail()
            ->call('addDeclarationInMonth', 8)
            ->assertSet('selectedMonth', 8)
            ->assertDispatched('cd-scroll-to-docs');
    }
}
