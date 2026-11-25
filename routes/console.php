<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Mueve los archivos subidos antes de la migración a disco privado
| (storage/app/public/{materiales,tareas,entregas}) a storage/app/private.
| Las rutas guardadas en la base de datos no cambian.
*/
Artisan::command('archivos:privatizar', function () {
    $publico = \Illuminate\Support\Facades\Storage::disk(\App\Support\ArchivoPrivado::DISCO_ANTIGUO);
    $privado = \Illuminate\Support\Facades\Storage::disk(\App\Support\ArchivoPrivado::DISCO);
    $movidos = 0;

    foreach (\App\Support\ArchivoPrivado::CARPETAS as $carpeta) {
        foreach ($publico->allFiles($carpeta) as $ruta) {
            if (!$privado->exists($ruta)) {
                $privado->writeStream($ruta, $publico->readStream($ruta));
            }
            $publico->delete($ruta);
            $movidos++;
            $this->line("Movido: {$ruta}");
        }
    }

    $this->info("Listo: {$movidos} archivo(s) movidos al disco privado.");
})->purpose('Mover archivos de materiales, tareas y entregas al disco privado');

/*
| Crea los cursos (materia + sección) que falten y enlaza horarios,
| historial y módulos. Hace lo mismo que la migración de datos de cursos y
| se puede repetir sin duplicar nada. Útil después de ejecutar un seeder
| que inserta horarios directamente en la base.
*/
Artisan::command('cursos:sincronizar', function () {
    $migracion = require database_path('migrations/2026_11_12_000002_vincular_datos_existentes_a_cursos.php');
    $migracion->up();

    $this->info('Listo: cursos sincronizados.');
})->purpose('Crear los cursos que falten y enlazar los datos existentes');
