<?php

namespace App\Http\Controllers;

use App\Http\Requests\DescargarActaRequest;
use App\Models\Curso;
use App\Models\Section;
use App\Models\Subject;
use App\Services\ActaService;
use App\Services\ExportadorActa;
use App\Support\AccesoCurso;
use Illuminate\Support\Str;

/**
 * Descarga del acta de calificaciones de un curso.
 *
 * GET /api/cursos/{curso}/acta?formato=pdf|xlsx               (ruta nueva)
 * GET /api/subjects/{subject}/sections/{section}/acta?formato=  (ruta anterior, se conserva)
 *
 * Pueden descargarla el admin y el profesor titular del curso (CursoPolicy::descargarActa).
 */
class ActaController extends Controller
{
    public function __construct(
        private ActaService $actaService,
        private ExportadorActa $exportador,
    ) {}

    /** Ruta nueva, por curso. */
    public function descargarCurso(DescargarActaRequest $request, Curso $curso)
    {
        $this->authorize('descargarActa', $curso);

        if (!$curso->horarios()->exists()) {
            return $this->error('Esta materia no se dicta en la sección indicada', 422);
        }

        return $this->archivo($curso->subject, $curso->section, $request->validated()['formato'] ?? 'pdf');
    }

    /** Ruta anterior: busca el curso de la materia en la sección y usa la nueva. */
    public function descargar(DescargarActaRequest $request, Subject $subject, Section $section)
    {
        $curso = Curso::where('subject_id', $subject->id)->where('section_id', $section->id)->first();

        if (!$curso) {
            // Igual que antes: el admin recibe "no se dicta ahí"; el resto, sin permiso
            return AccesoCurso::esAdmin($request->user())
                ? $this->error('Esta materia no se dicta en la sección indicada', 422)
                : $this->error('No tienes permiso para descargar el acta de este curso', 403);
        }

        return $this->descargarCurso($request, $curso);
    }

    private function archivo(Subject $subject, Section $section, string $formato)
    {
        $acta = $this->actaService->generar($subject, $section);
        $nombre = 'acta-' . Str::slug("{$acta['materia']} {$acta['grado']} {$acta['seccion']} {$acta['anio_lectivo']}")
            . ($acta['cerrado'] ? '' : '-provisional');

        if ($formato === 'xlsx') {
            return response()->download(
                $this->exportador->excel($acta),
                "{$nombre}.xlsx",
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
            )->deleteFileAfterSend();
        }

        return response($this->exportador->pdf($acta), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$nombre}.pdf\"",
        ]);
    }
}
