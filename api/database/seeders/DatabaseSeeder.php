<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $catalogo = SeedSupport::cargarCatalogo();
        $passwordHash = Hash::make(SeedSupport::DEMO_CONTRASENA);

        $cuentas = DB::transaction(function () use ($catalogo, $passwordHash): array {
            $this->call(CatalogoSeeder::class);

            $usuariosSeeder = new UsuariosDemoSeeder();
            $resultado = $usuariosSeeder->seedFromCatalog($catalogo, $passwordHash);

            $casosSeeder = new CasosDemoSeeder();
            $casosSeeder->seedFromCatalog($catalogo, $resultado['porCorreo']);

            return $resultado['cuentas'];
        });

        if ($this->command !== null) {
            $this->imprimirCuentas($cuentas);
        }
    }

    /**
     * @param  array<int, array{lugar: string, nombre: string, correo: string, contrasena: string}>  $cuentas
     */
    private function imprimirCuentas(array $cuentas): void
    {
        $orden = [
            'administrador' => 0,
            'cliente' => 1,
            'empresa' => 2,
            'empresa · administrativo' => 3,
            'empresa · técnico' => 4,
            'negocio' => 5,
        ];

        usort($cuentas, static function (array $a, array $b) use ($orden): int {
            $ordA = $orden[$a['lugar']] ?? 9;
            $ordB = $orden[$b['lugar']] ?? 9;
            if ($ordA !== $ordB) {
                return $ordA <=> $ordB;
            }

            return strcmp($a['nombre'], $b['nombre']);
        });

        $this->command->newLine();
        $this->command->info('Cuentas de prueba (se pueden repetir; no se duplican):');
        $this->command->table(
            ['Rol / Lugar', 'Nombre', 'Correo', 'Contraseña'],
            array_map(
                static fn (array $c): array => [$c['lugar'], $c['nombre'], $c['correo'], $c['contrasena']],
                $cuentas,
            ),
        );
        $this->command->line('El login en desarrollo abre con el administrador; el resto entra con la misma contraseña demo.');
    }
}
