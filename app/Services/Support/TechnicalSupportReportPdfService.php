<?php

namespace App\Services\Support;

use App\Models\TechnicalSupportReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;

class TechnicalSupportReportPdfService
{
    public function catalog(): array
    {
        return [
            'contpaqi_contabilidad_install' => ['title' => 'Instalación de CONTPAQi Contabilidad', 'description' => 'Instalación del sistema, componentes y validación inicial.'],
            'contpaqi_contabilidad_reinstall' => ['title' => 'Reinstalación de CONTPAQi Contabilidad', 'description' => 'Instalación limpia, componentes y validación inicial del sistema.'],
            'contpaqi_reinstall_components' => ['title' => 'Reinstalación de CONTPAQi y sus complementos', 'description' => 'Instalación limpia del sistema, instalación de sus componentes complementarios y validación inicial.'],
            'contpaqi_nominas_install' => ['title' => 'Instalación de CONTPAQi Nóminas', 'description' => 'Instalación del sistema, componentes y validación inicial.'],
            'contpaqi_nominas_reinstall' => ['title' => 'Reinstalación de CONTPAQi Nóminas', 'description' => 'Instalación limpia, componentes y validación inicial del sistema.'],
            'contpaqi_errors' => ['title' => 'Resolución de errores de CONTPAQi', 'description' => 'Diagnóstico y corrección de incidencias de operación o acceso.'],
            'company_database_access_error' => ['title' => 'Corrección de error de base de datos y restablecimiento de acceso a empresa', 'description' => 'Diagnóstico y resolución del error que impedía ingresar a una empresa.'],
            'contpaqi_contabilidad_update' => ['title' => 'Actualización de CONTPAQi Contabilidad', 'description' => 'Actualización normal en un equipo o terminal.'],
            'contpaqi_contabilidad_server_update' => ['title' => 'Actualización de servidor de CONTPAQi Contabilidad', 'description' => 'Actualización del servidor con registro de todas las versiones aplicadas.'],
            'contpaqi_nominas_update' => ['title' => 'Actualización de CONTPAQi Nóminas', 'description' => 'Actualización normal en un equipo o terminal.'],
            'contpaqi_nominas_server_update' => ['title' => 'Actualización de servidor de CONTPAQi Nóminas', 'description' => 'Actualización del servidor con registro de todas las versiones aplicadas.'],
            'contpaqi_backup_restore' => ['title' => 'Respaldo o restauración de CONTPAQi', 'description' => 'Generación, validación o recuperación de respaldos autorizados.'],
            'office_install' => ['title' => 'Instalación de Microsoft Office', 'description' => 'Instalación, activación autorizada y pruebas de las aplicaciones.'],
            'autocad_install' => ['title' => 'Instalación de AutoCAD', 'description' => 'Instalación y comprobación inicial de AutoCAD.'],
            'autocad_license_activation' => ['title' => 'Activación de licencia de AutoCAD', 'description' => 'Activación y validación de la licencia de AutoCAD.'],
            'office_license_activation' => ['title' => 'Activación de licencia de Microsoft Office', 'description' => 'Activación y comprobación de la licencia de Microsoft Office en el equipo.'],
            'excel_addin_activation' => ['title' => 'Activación de complemento de Excel', 'description' => 'Activación y comprobación del complemento en Microsoft Excel.'],
            'linked_spreadsheets_correction' => ['title' => 'Corrección de hojas de cálculo vinculadas', 'description' => 'Revisión y corrección de vínculos entre hojas de cálculo.'],
            'office_2013_uninstall' => ['title' => 'Desinstalación de Microsoft Office 2013', 'description' => 'Retiro completo de Microsoft Office 2013 antes de instalar la versión nueva.'],
            'office_2019_install' => ['title' => 'Instalación de Microsoft Office 2019', 'description' => 'Instalación y comprobación de las aplicaciones de Microsoft Office 2019.'],
            'office_2019_activation' => ['title' => 'Activación de Microsoft Office 2019 y corrección de errores de activación', 'description' => 'Activación de la licencia y corrección de los errores que impedían completarla.'],
            'excel_addin_persistence' => ['title' => 'Configuración del complemento de hoja de cálculo de Excel para mantenerlo activo', 'description' => 'Configuración de Excel para que el complemento de hoja de cálculo permanezca activo al abrir el programa.'],
            'report_linked_files_bug_fix' => ['title' => 'Corrección de error en los archivos enlazados del sistema de reportes', 'description' => 'Diagnóstico y corrección del error al enlazar archivos en el sistema de reportes.'],
            'microsoft_365_install' => ['title' => 'Instalación de Microsoft 365', 'description' => 'Instalación y comprobación de las aplicaciones de Microsoft 365.'],
            'microsoft_365_refresh' => ['title' => 'Desinstalación e instalación actualizada de Microsoft 365', 'description' => 'Retiro de la instalación anterior, instalación de la versión vigente y comprobación de funcionamiento.'],
            'claude_addin_setup' => ['title' => 'Configuración del complemento de Claude en Microsoft 365', 'description' => 'Instalación, configuración y validación del complemento de Claude.'],
            'claude_addin_activation' => ['title' => 'Activación del complemento de Claude en Microsoft 365', 'description' => 'Activación y comprobación del complemento de Claude en Microsoft 365.'],
            'audictamen_crystal_reports_install' => ['title' => 'Instalación del componente de Crystal Reports para AUDICTAMEN', 'description' => 'Instalación y comprobación del componente requerido para generar reportes en AUDICTAMEN.'],
            'microsoft_store_compatibility_update' => ['title' => 'Actualización de Windows para compatibilidad con Microsoft Store', 'description' => 'Actualización del equipo y comprobación de acceso a Microsoft Store para instalar Microsoft 365.'],
            'sql_server_2012_restore' => ['title' => 'Restauración de base de datos empresarial en SQL Server 2012', 'description' => 'Ejecución de comandos de restauración y validación de la base de datos empresarial.'],
            'sql_server_2012_install' => ['title' => 'Instalación de SQL Server 2012', 'description' => 'Instalación y configuración del motor de base de datos.'],
            'sql_server_management_studio_install' => ['title' => 'Instalación de SQL Server Management Studio', 'description' => 'Instalación de la herramienta de administración de SQL Server.'],
            'powershell_2_fix' => ['title' => 'Corrección de problema con PowerShell 2.0', 'description' => 'Ajuste del componente requerido para la operación del sistema.'],
            'database_catalog_products_import' => ['title' => 'Importación de catálogos y productos desde base de datos', 'description' => 'Carga y comprobación de catálogos y productos.'],
            'database_catalog_products_export' => ['title' => 'Exportación de catálogos y productos de la base de datos', 'description' => 'Extracción de catálogos y productos de la base de datos.'],
            'ifacture_services_photo_record' => ['title' => 'Registro fotográfico de servicios manejados en iFacture', 'description' => 'Documentación visual de los servicios configurados en iFacture.'],
            'sql_terminal_access_setup' => ['title' => 'Configuración de acceso SQL desde terminales', 'description' => 'Habilitación y comprobación del acceso a la base de datos desde las terminales autorizadas.'],
            'intern_email_creation' => ['title' => 'Creación de cuentas de correo para becarios', 'description' => 'Creación de las cuentas institucionales y preparación de sus credenciales de acceso.'],
            'email_web_access_limits' => ['title' => 'Configuración de accesos web y límites de correo', 'description' => 'Configuración de los accesos en Internet y aplicación de los límites correspondientes.'],
            'email_setup' => ['title' => 'Configuración de correo electrónico', 'description' => 'Alta y comprobación de cuentas en el equipo o dispositivo.'],
            'email_account_repair' => ['title' => 'Reparación de cuenta de correo electrónico', 'description' => 'Corrección de fallas de funcionamiento de la cuenta de correo.'],
            'email_installation' => ['title' => 'Instalación de correo electrónico', 'description' => 'Instalación, alta y comprobación de la cuenta de correo en el equipo.'],
            'email_local_backup' => ['title' => 'Respaldo local de correo, configuración, contactos y calendario', 'description' => 'Resguardo de la información y parámetros de la cuenta antes del cambio de equipo.'],
            'email_data_migration' => ['title' => 'Migración de correo y datos al equipo nuevo', 'description' => 'Transferencia y validación del correo, contactos, calendario y configuración en el equipo destino.'],
            'email_pop_to_imap' => ['title' => 'Cambio de cuenta de correo de POP a IMAP y sincronización inicial', 'description' => 'Configuración de la cuenta mediante IMAP y comprobación de su sincronización inicial.'],
            'windows_startup_ini_removal' => ['title' => 'Eliminación de archivo .ini del inicio de Windows', 'description' => 'Retiro del archivo de configuración que se abría al iniciar o reiniciar el equipo.'],
            'computer_printer_connection' => ['title' => 'Conexión de computadora a impresora', 'description' => 'Vinculación del equipo con la impresora y comprobación de impresión.'],
            'computer_relocation' => ['title' => 'Reubicación y reconexión de equipo de cómputo', 'description' => 'Cambio físico de ubicación, reconexión y comprobación del equipo.'],
            'windows_contpaqi_compatibility_update' => ['title' => 'Actualización de Windows para compatibilidad con CONTPAQi', 'description' => 'Actualización del sistema operativo y validación de compatibilidad con CONTPAQi.'],
            'ssd_full_backup' => ['title' => 'Respaldo integral de información y configuraciones', 'description' => 'Resguardo de archivos, parámetros y configuraciones del equipo.'],
            'ssd_corrected_system_migration' => ['title' => 'Instalación de nueva unidad SSD y migración corregida del sistema', 'description' => 'Migración del sistema y la información a una nueva unidad SSD, corrigiendo errores detectados.'],
            'ssd_diagnosis_repair' => ['title' => 'Diagnóstico y reparación de unidad SSD anterior', 'description' => 'Revisión, corrección y comprobación de la unidad SSD reemplazada.'],
            'printer_setup' => ['title' => 'Configuración de impresora o escáner', 'description' => 'Instalación de controladores, conexión y pruebas de impresión.'],
            'network_setup' => ['title' => 'Configuración de red', 'description' => 'Ajuste de conectividad local, recursos compartidos o acceso a Internet.'],
            'network_startup_diagnosis' => ['title' => 'Diagnóstico de lentitud de red al iniciar Windows', 'description' => 'Revisión de eventos de arranque, conexión y aplicaciones de inicio.'],
            'network_adapter_power_settings' => ['title' => 'Ajuste de energía del adaptador Ethernet', 'description' => 'Configuración de energía para mantener activo el adaptador de red.'],
            'windows_fast_startup_disable' => ['title' => 'Desactivación del inicio rápido de Windows', 'description' => 'Ajuste del arranque para cargar de nuevo el controlador de red.'],
            'network_stack_reset' => ['title' => 'Restablecimiento de red y limpieza de caché DNS', 'description' => 'Restablecimiento de IP y Winsock y limpieza de DNS.'],
            'ifacture_server_name_resolution' => ['title' => 'Configuración de acceso a iFacture mediante el nombre del servidor', 'description' => 'Configuración y comprobación del acceso por nombre de red para no depender de una dirección IP fija.'],
            'antivirus_web_access' => ['title' => 'Corrección de acceso lento a sitios web por configuración del antivirus', 'description' => 'Revisión del retraso al validar páginas y ajuste de la configuración del antivirus.'],
            'contpaqi_timezone' => ['title' => 'Corrección de zona horaria para CONTPAQi Nóminas', 'description' => 'Ajuste de la región y zona horaria del equipo para el funcionamiento de CONTPAQi Nóminas.'],
            'timezone_services' => ['title' => 'Corrección del cambio de zona horaria al iniciar o apagar el equipo', 'description' => 'Revisión y ajuste de los servicios de Windows relacionados con la hora.'],
            'network_cable_diagnosis' => ['title' => 'Diagnóstico de falla en cable de red', 'description' => 'Identificación del cable y comprobación de la falla de conectividad.'],
            'network_connector_retermination' => ['title' => 'Reponchado de conector de red', 'description' => 'Corrección de la punta con falso contacto y prueba de conexión.'],
            'network_cable_node_repair' => ['title' => 'Cambio de conexión de red, reponchado y pruebas del nodo', 'description' => 'Reponchado y prueba de los conectores, con cambio de nodo de red.'],
            'network_cable_route_diagnosis' => ['title' => 'Diagnóstico de falla en el recorrido del cable de red', 'description' => 'Revisión de la trayectoria del cable tras las pruebas de conectividad.'],
            'command_performance_correction' => ['title' => 'Corrección de comandos para mejorar el rendimiento del equipo', 'description' => 'Revisión y corrección de los comandos que ralentizaban el equipo para recuperar su velocidad de operación.'],
            'user_admin_permissions' => ['title' => 'Asignación de permisos de administrador al usuario del equipo', 'description' => 'Configuración de los permisos de administrador del usuario para poder ejecutar procesos que lo requieren, como los de iFacture.'],
            'excel_repair' => ['title' => 'Reparación de Microsoft Excel', 'description' => 'Diagnóstico y reparación de Excel para restablecer su funcionamiento.'],
            'windows_setup' => ['title' => 'Configuración de Windows', 'description' => 'Ajustes del sistema, usuarios, controladores y actualizaciones.'],
            'antivirus_install' => ['title' => 'Instalación o configuración de antivirus', 'description' => 'Instalación, actualización y comprobación de protección.'],
            'data_migration' => ['title' => 'Migración de información', 'description' => 'Transferencia controlada de archivos y validación en el equipo destino.'],
            'general_diagnosis' => ['title' => 'Diagnóstico general de equipo', 'description' => 'Revisión de hardware, sistema operativo y aplicaciones.'],
            'computer_performance_diagnosis' => ['title' => 'Diagnóstico de lentitud y consumo de recursos del equipo', 'description' => 'Revisión de memoria, almacenamiento, procesos y aplicaciones de inicio.'],
            'unneeded_software_removal' => ['title' => 'Desinstalación de aplicaciones y componentes no requeridos', 'description' => 'Retiro de programas indicados y sus componentes asociados.'],
            'startup_residual_cleanup' => ['title' => 'Limpieza de componentes residuales y entradas de inicio automático', 'description' => 'Revisión y retiro de residuos de programas desinstalados.'],
            'hardware_inventory_for_quote' => ['title' => 'Levantamiento de características del equipo para cotización', 'description' => 'Registro de las características actuales del equipo, sin precios ni propuesta comercial.'],
        ];
    }

    public function data(TechnicalSupportReport $report): array
    {
        $issuedAt = CarbonImmutable::instance($report->issued_at)
            ->timezone(config('support.timezone', 'America/Mexico_City'))
            ->locale('es');

        return [
            'serial' => $report->folio,
            'issuedAt' => $issuedAt,
            'issuedAtLong' => ucfirst($issuedAt->isoFormat('dddd, D [de] MMMM [de] YYYY, HH:mm:ss')).' '.$issuedAt->format('T'),
            'responsible' => $report->responsible,
            'serviceRecipient' => $report->service_recipient,
            'title' => 'Soporte técnico',
            'addressee' => 'Atención: A quién corresponda',
            'supports' => $report->supports ?? [],
            'details' => $report->details ?? [],
            'filename' => $this->filename($report),
        ];
    }

    public function generate(TechnicalSupportReport $report): string
    {
        File::ensureDirectoryExists(storage_path('fonts'));

        $data = $this->data($report);
        $landscape = data_get($report->details, 'report_kind') === 'hardware_inventory';
        $pdf = Pdf::loadView('pdf.technical-support-report', [
            ...$data,
            'logo' => $this->dataUri(public_path('img/delivery-notes/datamid-logo.png')),
            'headerDecoration' => $this->dataUri(public_path('img/delivery-notes/datamid-header.png')),
            'footerDecoration' => $this->dataUri(public_path('img/delivery-notes/datamid-footer.png')),
            'signatureImage' => $this->dataUri(public_path('img/support/julian-emiliano-signature.png')),
        ])->setPaper('letter', $landscape ? 'landscape' : 'portrait');

        $dompdf = $pdf->getDomPDF();
        $dompdf->add_info('Title', 'Reporte de soporte técnico '.$report->folio);
        $dompdf->add_info('Author', $report->responsible);
        $dompdf->add_info('Subject', 'Formato membretado de soporte técnico');

        $pdf->render();
        $headerPath = public_path('img/delivery-notes/datamid-header.png');
        $logoPath = public_path('img/delivery-notes/datamid-logo.png');
        $footerPath = public_path('img/delivery-notes/datamid-footer.png');

        $dompdf->getCanvas()->page_script(static function ($pageNumber, $pageCount, $canvas) use ($headerPath, $logoPath, $footerPath, $landscape): void {
            if ($pageNumber === 1) {
                return;
            }

            $canvas->image($headerPath, 0, 0, 108, 107);
            $canvas->image($logoPath, $landscape ? 618 : 438, 28, 120, 36);
            $canvas->image($footerPath, 0, $landscape ? 378 : 611, $landscape ? 792 : 612, $landscape ? 234 : 181);
        });

        return $pdf->output();
    }

    private function filename(TechnicalSupportReport $report): string
    {
        $serviceNames = collect($report->supports ?? [])
            ->map(fn (array $support): string => match ($support['key'] ?? '') {
                'contpaqi_contabilidad_install' => 'inst-cont',
                'contpaqi_contabilidad_reinstall' => 'reinst-cont',
                'contpaqi_reinstall_components' => 'reinst-contpaqi-complementos',
                'contpaqi_nominas_install' => 'inst-nom',
                'contpaqi_nominas_reinstall' => 'reinst-nom',
                'contpaqi_errors' => 'errores-contpaqi',
                'company_database_access_error' => 'acceso-base-datos-empresa',
                'contpaqi_contabilidad_update' => 'act-cont',
                'contpaqi_contabilidad_server_update' => 'act-srv-cont',
                'contpaqi_nominas_update' => 'act-nom',
                'contpaqi_nominas_server_update' => 'act-srv-nom',
                'contpaqi_backup_restore' => 'respaldo-contpaqi',
                'office_install' => 'inst-office',
                'autocad_install' => 'inst-autocad',
                'autocad_license_activation' => 'act-lic-autocad',
                'office_license_activation' => 'act-office',
                'excel_addin_activation' => 'activar-complemento-excel',
                'linked_spreadsheets_correction' => 'hojas-vinculadas',
                'office_2013_uninstall' => 'desinst-office-2013',
                'office_2019_install' => 'inst-office-2019',
                'office_2019_activation' => 'act-office-2019',
                'excel_addin_persistence' => 'complemento-excel',
                'report_linked_files_bug_fix' => 'archivos-enlazados',
                'microsoft_365_install' => 'inst-m365',
                'microsoft_365_refresh' => 'm365',
                'claude_addin_setup' => 'claude',
                'claude_addin_activation' => 'act-claude',
                'audictamen_crystal_reports_install' => 'inst-crystal-audictamen',
                'microsoft_store_compatibility_update' => 'act-store',
                'sql_server_2012_restore' => 'restaurar-sql2012',
                'sql_server_2012_install' => 'inst-sql2012',
                'sql_server_management_studio_install' => 'inst-ssms',
                'powershell_2_fix' => 'corregir-powershell2',
                'database_catalog_products_import' => 'importar-catalogos-productos',
                'database_catalog_products_export' => 'exportar-catalogos-productos',
                'ifacture_services_photo_record' => 'registro-servicios-ifacture',
                'sql_terminal_access_setup' => 'acceso-sql',
                'intern_email_creation' => 'correos-becarios',
                'email_web_access_limits' => 'limites-correo',
                'email_setup' => 'config-correo',
                'email_account_repair' => 'reparar-correos',
                'user_admin_permissions' => 'permisos-administrador',
                'email_installation' => 'inst-correo',
                'email_local_backup' => 'respaldo-correo',
                'email_data_migration' => 'migracion-correo',
                'email_pop_to_imap' => 'pop-imap',
                'windows_startup_ini_removal' => 'quitar-ini',
                'computer_printer_connection' => 'conexion-impresora',
                'computer_relocation' => 'reubicar-equipo',
                'windows_contpaqi_compatibility_update' => 'act-windows-contpaqi',
                'ssd_full_backup' => 'respaldo-ssd',
                'ssd_corrected_system_migration' => 'migracion-ssd',
                'ssd_diagnosis_repair' => 'reparar-ssd',
                'printer_setup' => 'config-impresora',
                'network_setup' => 'config-red',
                'network_startup_diagnosis' => 'diagnostico-red-inicio',
                'network_adapter_power_settings' => 'energia-adaptador-red',
                'windows_fast_startup_disable' => 'inicio-rapido-windows',
                'network_stack_reset' => 'restablecer-red-dns',
                'ifacture_server_name_resolution' => 'nombre-servidor-ifacture',
                'antivirus_web_access' => 'acceso-web-antivirus',
                'contpaqi_timezone' => 'zona-horaria-nominas',
                'timezone_services' => 'servicios-zona-horaria',
                'network_cable_diagnosis' => 'diagnostico-cable-red',
                'network_connector_retermination' => 'reponchado-red',
                'network_cable_node_repair' => 'cambio-nodo-red',
                'network_cable_route_diagnosis' => 'diagnostico-recorrido-cable',
                'command_performance_correction' => 'correccion-comandos',
                'excel_repair' => 'reparar-excel',
                'windows_setup' => 'config-windows',
                'antivirus_install' => 'antivirus',
                'data_migration' => 'migracion-datos',
                'general_diagnosis' => 'diagnostico',
                'computer_performance_diagnosis' => 'diagnostico-rendimiento',
                'unneeded_software_removal' => 'desinstalacion-programas',
                'startup_residual_cleanup' => 'limpieza-inicio',
                'hardware_inventory_for_quote' => 'caracteristicas-equipo-cotizacion',
                default => 'soporte',
            })
            ->unique()
            ->implode('-');

        return $report->folio.($serviceNames !== '' ? '-'.$serviceNames : '').'.pdf';
    }

    private function dataUri(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        $mime = mime_content_type($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
    }
}
