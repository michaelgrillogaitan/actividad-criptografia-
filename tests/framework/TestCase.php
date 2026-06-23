<?php
/**
 * Framework de pruebas minimalista — no requiere PHPUnit.
 * Cada suite extiende esta clase e implementa métodos test*().
 */
abstract class TestCase {

    protected array $results = [];
    protected int   $passed  = 0;
    protected int   $failed  = 0;

    /** Ejecuta todos los métodos que empiecen con "test" */
    public function run(): array {
        $methods = array_filter(get_class_methods($this), fn($m) => str_starts_with($m, 'test'));
        foreach ($methods as $method) {
            try {
                $this->setUp();
                $this->$method();
            } catch (Throwable $e) {
                $this->registrar('ERROR', $method, $e->getMessage());
                $this->failed++;
            }
        }
        return $this->results;
    }

    public function summary(): array {
        return [
            'passed' => $this->passed,
            'failed' => $this->failed,
            'total'  => $this->passed + $this->failed,
        ];
    }

    /** Override en suites que necesiten setup por prueba */
    protected function setUp(): void {}

    // ── Assertions ───────────────────────────────────────────────────────────

    protected function assertTrue(string $nombre, bool $cond, string $razon = ''): void {
        if ($cond) {
            $this->registrar('PASS', $nombre);
            $this->passed++;
        } else {
            $this->registrar('FAIL', $nombre, $razon ?: 'Se esperaba TRUE');
            $this->failed++;
        }
    }

    protected function assertFalse(string $nombre, bool $cond, string $razon = ''): void {
        $this->assertTrue($nombre, !$cond, $razon ?: 'Se esperaba FALSE');
    }

    protected function assertEqual(string $nombre, mixed $esperado, mixed $actual): void {
        $this->assertTrue(
            $nombre,
            $esperado === $actual,
            "Esperado: " . json_encode($esperado) . " | Obtenido: " . json_encode($actual)
        );
    }

    protected function assertNotEqual(string $nombre, mixed $a, mixed $b): void {
        $this->assertTrue($nombre, $a !== $b, "No debían ser iguales: " . json_encode($a));
    }

    protected function assertContains(string $nombre, string $haystack, string $needle): void {
        $this->assertTrue($nombre, str_contains($haystack, $needle),
            "'{$needle}' no encontrado en resultado");
    }

    protected function assertNotEmpty(string $nombre, mixed $val): void {
        $this->assertTrue($nombre, !empty($val), 'El valor no debería estar vacío');
    }

    protected function assertGreaterThan(string $nombre, int $min, int $actual): void {
        $this->assertTrue($nombre, $actual > $min, "Esperado > {$min}, obtenido {$actual}");
    }

    protected function assertThrows(string $nombre, callable $fn, string $excClass = Throwable::class): void {
        try {
            $fn();
            $this->registrar('FAIL', $nombre, "Se esperaba excepción {$excClass} pero no se lanzó");
            $this->failed++;
        } catch (Throwable $e) {
            if ($e instanceof $excClass) {
                $this->registrar('PASS', $nombre);
                $this->passed++;
            } else {
                $this->registrar('FAIL', $nombre, "Excepción inesperada: " . get_class($e) . " – " . $e->getMessage());
                $this->failed++;
            }
        }
    }

    private function registrar(string $status, string $nombre, string $razon = ''): void {
        $this->results[] = compact('status', 'nombre', 'razon');
    }
}
