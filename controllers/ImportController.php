<?php
require_once __DIR__ . '/../models/UsuarioModel.php';
require_once __DIR__ . '/../models/AuditoriaModel.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../utils/XlsxReader.php';

class ImportController {
    private UsuarioModel   $usuarios;
    private AuditoriaModel $auditoria;

    public function __construct() {
        $this->usuarios  = new UsuarioModel();
        $this->auditoria = new AuditoriaModel();
    }

    public function mostrar(): void {
        Auth::requerir('administrador');
        include_once __DIR__ . '/../views/administrador/importar_usuarios.php';
    }

    public function descargarPlantilla(): void {
        Auth::requerir('administrador');
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="plantilla_usuarios.csv"');
        // BOM UTF-8 para que Excel lo abra correctamente
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        if ($out === false) { exit; }
        fputcsv($out, ['nombre','apellido','documento_identidad','email','telefono',
                       'rol','password','torre','apartamento','tipo_vehiculo','dia_cobro']);
        fputcsv($out, ['Juan','Pérez','12345678','juan@email.com','3001234567',
                       'titular','Contraseña123','Torre A','101','carro','5']);
        fputcsv($out, ['María','López','87654321','maria@email.com','',
                       'celador','Contraseña123','','','','']);
        fclose($out);
        exit;
    }

    public function importar(): void {
        Auth::requerir('administrador');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->mostrar();
            return;
        }

        $file = $_FILES['archivo'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['import_error'] = 'No se recibió ningún archivo o ocurrió un error al subirlo.';
            header('Location: ' . BASE_URL . 'views/administrador/importar_usuarios.php');
            exit;
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'csv', 'xls'])) {
            $_SESSION['import_error'] = 'Formato no admitido. Sube un archivo .xlsx o .csv';
            header('Location: ' . BASE_URL . 'views/administrador/importar_usuarios.php');
            exit;
        }

        if (in_array($ext, ['xlsx', 'xls']) && !XlsxReader::disponible()) {
            $_SESSION['import_error'] =
                'No se puede leer archivos Excel: la extensión ZIP de PHP no está habilitada. ' .
                'En XAMPP abre php.ini, busca ";extension=zip" y elimina el punto y coma, luego reinicia Apache. ' .
                'Por ahora guarda tu archivo como .csv desde Excel (Archivo → Guardar como → CSV UTF-8).';
            header('Location: ' . BASE_URL . 'views/administrador/importar_usuarios.php');
            exit;
        }

        try {
            $filas = $ext === 'csv' ? $this->leerCSV($file['tmp_name']) : XlsxReader::leer($file['tmp_name']);
        } catch (Throwable $e) {
            $_SESSION['import_error'] = 'Error al leer el archivo: ' . $e->getMessage();
            header('Location: ' . BASE_URL . 'views/administrador/importar_usuarios.php');
            exit;
        }

        if (count($filas) < 2) {
            $_SESSION['import_error'] = 'El archivo está vacío o solo contiene la fila de encabezados.';
            header('Location: ' . BASE_URL . 'views/administrador/importar_usuarios.php');
            exit;
        }

        $encabezados = array_map(fn($h) => strtolower(trim($h)), $filas[0]);
        $mapa        = array_flip($encabezados);

        $requeridas = ['nombre', 'apellido', 'documento_identidad', 'email', 'rol', 'password'];
        $faltantes  = array_diff($requeridas, array_keys($mapa));
        if ($faltantes) {
            $_SESSION['import_error'] = 'Faltan columnas obligatorias: ' . implode(', ', $faltantes);
            header('Location: ' . BASE_URL . 'views/administrador/importar_usuarios.php');
            exit;
        }

        $exitosos    = 0;
        $fallidos    = [];
        $advertencias = [];

        for ($i = 1; $i < count($filas); $i++) {
            $fila   = $filas[$i];
            $numFila = $i + 1;

            $d = [];
            foreach ($mapa as $col => $idx) {
                $d[$col] = trim($fila[$idx] ?? '');
            }

            // Validar campos obligatorios
            foreach ($requeridas as $req) {
                if (empty($d[$req])) {
                    $fallidos[] = "Fila {$numFila}: campo «{$req}» vacío.";
                    continue 2;
                }
            }

            // Validar email
            if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
                $fallidos[] = "Fila {$numFila}: email «{$d['email']}» no es válido.";
                continue;
            }
            if ($this->usuarios->getByEmail($d['email'])) {
                $fallidos[] = "Fila {$numFila}: el email «{$d['email']}» ya existe.";
                continue;
            }

            // Validar contraseña mínima
            if (strlen($d['password']) < 8) {
                $fallidos[] = "Fila {$numFila}: la contraseña debe tener al menos 8 caracteres.";
                continue;
            }

            // Buscar rol
            $rolRow = $this->usuarios->getRolPorNombre($d['rol']);
            if (!$rolRow) {
                $fallidos[] = "Fila {$numFila}: rol «{$d['rol']}» no reconocido. Válidos: titular, administrador, contador, celador, convivencia.";
                continue;
            }
            $rolId     = (int)$rolRow['id'];
            $rolNombre = strtolower(trim($d['rol']));

            // Validaciones extra para titular
            $diaCobro = null;
            if (in_array($rolNombre, ['titular','residente'], true)) {
                if (empty($d['torre']) || empty($d['apartamento'])) {
                    $fallidos[] = "Fila {$numFila}: los titulares deben tener torre y apartamento asignados.";
                    continue;
                }
                $diaCobro = (int)($d['dia_cobro'] ?? 0);
                if ($diaCobro < 1 || $diaCobro > 28) {
                    $fallidos[] = "Fila {$numFila}: el día de cobro debe ser un número entre 1 y 28.";
                    continue;
                }
            }

            // Resolver tipo_vehiculo antes de crear (vale para todos los roles)
            $aliasVehiculo = [
                'ninguno'         => 'ninguno',
                'sin vehiculo'    => 'ninguno',
                'sin parqueadero' => 'ninguno',
                'carro'           => 'carro',
                'moto'            => 'moto',
                'ambos'           => 'ambos',
                'carro y moto'    => 'ambos',
                'carro+moto'      => 'ambos',
                'moto y carro'    => 'ambos',
            ];
            $rawVehiculo  = strtolower(trim($d['tipo_vehiculo'] ?? $d['tipo_parqueadero'] ?? ''));
            $tipoVehiculo = $aliasVehiculo[$rawVehiculo] ?? 'ninguno';

            // Crear usuario
            try {
                $nuevoId = $this->usuarios->crear([
                    'rol_id'              => $rolId,
                    'nombre'              => $d['nombre'],
                    'apellido'            => $d['apellido'],
                    'email'               => $d['email'],
                    'telefono'            => $d['telefono'] ?: null,
                    'documento_identidad' => $d['documento_identidad'],
                    'password'            => $d['password'],
                    'dia_cobro'           => $diaCobro,
                    'tipo_vehiculo'       => $tipoVehiculo,
                ]);

                // Asignar apartamento para titular (crea torre y apto si no existen)
                if (in_array($rolNombre, ['titular','residente'], true)) {
                    $torreId = $this->usuarios->obtenerOCrearTorre($d['torre']);
                    $aptoId  = $this->usuarios->obtenerOCrearApartamento($torreId, $d['apartamento']);
                    $this->usuarios->asignarApartamento($nuevoId, $aptoId, $_SESSION['usuario_id']);
                }

                $this->auditoria->registrar($_SESSION['usuario_id'], 'importar_usuario', 'usuarios', $nuevoId);
                $exitosos++;

            } catch (Throwable $e) {
                $fallidos[] = "Fila {$numFila} ({$d['email']}): " . $e->getMessage();
            }
        }

        // Avisar si las columnas nuevas no están en la BD
        if (!$this->usuarios->columnaExiste('usuarios', 'dia_cobro')) {
            $advertencias[] = '⚠ dia_cobro y tipo_parqueadero no se guardaron porque las migraciones de BD están pendientes. ' .
                              'Ejecuta http://localhost/Kabash%20Retail_1/database/migrar.php y vuelve a importar.';
        }

        $_SESSION['import_resultado'] = compact('exitosos', 'fallidos', 'advertencias');
        header('Location: ' . BASE_URL . 'views/administrador/importar_usuarios.php');
        exit;
    }

    private function leerCSV(string $path): array {
        $filas  = [];
        $handle = fopen($path, 'r');
        if ($handle === false) { return []; }
        try {
            $bom = fread($handle, 3);
            if ($bom !== "\xEF\xBB\xBF") { rewind($handle); }

            while (($fila = fgetcsv($handle, 0, ',')) !== false) {
                if (array_filter($fila, fn($v) => trim($v) !== '')) {
                    $filas[] = $fila;
                }
            }
        } finally {
            fclose($handle);
        }
        return $filas;
    }
}
