<?php

namespace App\Controller;

use App\Entity\ControlGastos;
use App\Entity\DiagnosticoPlantel;
use App\Entity\Escuela;
use App\Entity\Plantel;
use App\Entity\PlanTrabajo;
use App\Entity\RendicionCuentas;
use App\Service\RiesgoHistoricoService;
use App\Service\RiesgoInstitucionalService;
use App\Service\RiesgoPlantelRankingService;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @Route("/estadistica")
 */
class EstadisticaController extends AbstractController
{
    /**
     * Panel único de indicadores para seguimiento y decisiones (KPI + vistas SQL existentes).
     *
     * @Route("/dashboard", name="estadistica_dashboard", methods={"GET"})
     */
    public function dashboard(RiesgoInstitucionalService $riesgoInstitucionalService, RiesgoHistoricoService $riesgoHistoricoService): Response
    {
        $em = $this->getDoctrine()->getManager();

        $kpis = [
            'planteles' => $this->countEntities($em, Plantel::class),
            'escuelas' => $this->countEntities($em, Escuela::class),
            'planes_trabajo' => $this->countEntities($em, PlanTrabajo::class),
            'rendiciones' => $this->countEntities($em, RendicionCuentas::class),
            'control_gastos' => $this->countEntities($em, ControlGastos::class),
            'diagnosticos' => $this->countEntities($em, DiagnosticoPlantel::class),
        ];

        $plantelProyecto = $this->snapshotProyectoPlanteles();
        $escuelaProyecto = $this->snapshotProyectoEscuelas();
        $carencias = $this->carenciasIndicadores();

        $riesgo = $riesgoInstitucionalService->evaluar($plantelProyecto, $carencias);

        $riesgoCharts = $this->buildRiesgoChartsPayload($riesgo);

        $chartsPayload = [
            'plantelProyecto' => $plantelProyecto,
            'escuelaProyecto' => $escuelaProyecto,
            'carencias' => array_values(array_filter($carencias, static function ($row) {
                return null !== $row['total'];
            })),
            'vistas_sql_ok' => null !== $plantelProyecto['total'] || null !== $escuelaProyecto['total'] || \count(array_filter($carencias, static function ($r) {
                return null !== $r['total'];
            })) > 0,
            'riesgo' => [
                'indice' => $riesgo['indice'],
                'nivel' => $riesgo['nivel'],
            ],
            'riesgoCharts' => $riesgoCharts,
        ];

        $riesgoHistoricoService->registrar($riesgo);

        return $this->render('estadistica/dashboard.html.twig', [
            'kpis' => $kpis,
            'plantel_proyecto' => $plantelProyecto,
            'escuela_proyecto' => $escuelaProyecto,
            'carencias' => $carencias,
            'charts_payload' => $chartsPayload,
            'riesgo' => $riesgo,
            'riesgo_historico_serie' => $riesgoHistoricoService->ultimasSeries(24),
        ]);
    }

    /**
     * Ranking de planteles por acumulación de factores de riesgo (carencias + sin proyecto).
     *
     * @Route("/riesgo/planteles", name="estadistica_riesgo_ranking", methods={"GET"})
     */
    public function riesgoRanking(RiesgoPlantelRankingService $riesgoPlantelRankingService): Response
    {
        return $this->render('estadistica/riesgo_ranking.html.twig', [
            'ranking' => $riesgoPlantelRankingService->ranking(),
        ]);
    }

    /**
     * @Route("/riesgo", name="estadistica_riesgo", methods={"GET"})
     */
    public function riesgo(RiesgoInstitucionalService $riesgoInstitucionalService): Response
    {
        $plantelProyecto = $this->snapshotProyectoPlanteles();
        $carencias = $this->carenciasIndicadores();
        $riesgo = $riesgoInstitucionalService->evaluar($plantelProyecto, $carencias);
        $riesgoCharts = $this->buildRiesgoChartsPayload($riesgo);

        return $this->render('estadistica/riesgo.html.twig', [
            'plantel_proyecto' => $plantelProyecto,
            'carencias' => $carencias,
            'riesgo' => $riesgo,
            'riesgo_charts' => $riesgoCharts,
        ]);
    }

    /**
     * @Route("/export/dashboard", name="estadistica_export_dashboard", methods={"GET"})
     */
    public function exportDashboard(): StreamedResponse
    {
        $em = $this->getDoctrine()->getManager();
        $kpis = [
            'planteles' => $this->countEntities($em, Plantel::class),
            'escuelas' => $this->countEntities($em, Escuela::class),
            'planes_trabajo' => $this->countEntities($em, PlanTrabajo::class),
            'rendiciones' => $this->countEntities($em, RendicionCuentas::class),
            'control_gastos' => $this->countEntities($em, ControlGastos::class),
            'diagnosticos' => $this->countEntities($em, DiagnosticoPlantel::class),
        ];
        $plantelProyecto = $this->snapshotProyectoPlanteles();
        $escuelaProyecto = $this->snapshotProyectoEscuelas();
        $carencias = $this->carenciasIndicadores();

        return $this->csvStreamResponse(function ($out) use ($kpis, $plantelProyecto, $escuelaProyecto, $carencias): void {
            fputcsv($out, ['Tipo', 'Clave', 'Valor']);
            foreach ($kpis as $clave => $valor) {
                fputcsv($out, ['KPI', $clave, (string) $valor]);
            }
            fputcsv($out, ['Proyecto planteles', 'total', (string) ($plantelProyecto['total'] ?? '')]);
            fputcsv($out, ['Proyecto planteles', 'con', (string) ($plantelProyecto['con'] ?? '')]);
            fputcsv($out, ['Proyecto planteles', 'sin', (string) ($plantelProyecto['sin'] ?? '')]);
            fputcsv($out, ['Proyecto escuelas', 'total', (string) ($escuelaProyecto['total'] ?? '')]);
            fputcsv($out, ['Proyecto escuelas', 'con', (string) ($escuelaProyecto['con'] ?? '')]);
            fputcsv($out, ['Proyecto escuelas', 'sin', (string) ($escuelaProyecto['sin'] ?? '')]);
            foreach ($carencias as $c) {
                fputcsv($out, ['Carencia', $c['clave'], (string) ($c['total'] ?? '')]);
            }
        }, 'panel_estadistica.csv');
    }

    /**
     * @Route("/export/riesgo", name="estadistica_export_riesgo", methods={"GET"})
     */
    public function exportRiesgo(RiesgoInstitucionalService $riesgoInstitucionalService): StreamedResponse
    {
        $plantelProyecto = $this->snapshotProyectoPlanteles();
        $carencias = $this->carenciasIndicadores();
        $riesgo = $riesgoInstitucionalService->evaluar($plantelProyecto, $carencias);

        return $this->csvStreamResponse(function ($out) use ($riesgo): void {
            fputcsv($out, ['Campo', 'Valor']);
            fputcsv($out, ['indice', null !== $riesgo['indice'] ? (string) $riesgo['indice'] : '']);
            fputcsv($out, ['nivel', $riesgo['nivel']]);
            fputcsv($out, ['etiqueta_nivel', $riesgo['etiqueta_nivel']]);
            fputcsv($out, []);
            fputcsv($out, ['Factor tipo', 'Descripción', 'Exposición %', 'Detalle']);
            foreach ($riesgo['factores'] as $f) {
                fputcsv($out, [
                    $f['tipo'],
                    $f['descripcion'],
                    null !== $f['ratio_pct'] ? (string) $f['ratio_pct'] : '',
                    $f['detalle'],
                ]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Recomendación']);
            foreach ($riesgo['recomendaciones'] as $r) {
                fputcsv($out, [$r]);
            }
        }, 'analisis_riesgo.csv');
    }

    /**
     * @Route("/export/ranking-planteles", name="estadistica_export_ranking", methods={"GET"})
     */
    public function exportRanking(RiesgoPlantelRankingService $riesgoPlantelRankingService): StreamedResponse
    {
        $ranking = $riesgoPlantelRankingService->ranking();

        return $this->csvStreamResponse(function ($out) use ($ranking): void {
            fputcsv($out, ['id', 'nombre', 'puntos', 'factores']);
            foreach ($ranking as $row) {
                fputcsv($out, [
                    (string) $row['id'],
                    $row['nombre'],
                    (string) $row['puntos'],
                    implode('; ', $row['factores']),
                ]);
            }
        }, 'ranking_riesgo_planteles.csv');
    }

    /**
     * @Route("/plantel/proyecto", name="estadistica_plantel_proyecto")
     */
    public function plantelesProyecto(Request $request, PaginatorInterface $paginator)
    {
        //PAGINANDO CONSULTAS SQL
        $query="Select * FROM planteles_con_proyecto_view";
        $query2="SELECT * FROM total_planteles_view";
        $total=$this->prepareDatabaseQuery($query2)[0]["count"];
        $planteles=$this->preparePaginateDatabaseQuery($query,$request,$paginator);
        $con_proyectos=$planteles->getTotalItemCount();

        return $this->render('estadistica/plantelproyectos.html.twig', [
            'plantels' => $planteles,
            'proyectos_count'=>$con_proyectos,
            'withoutproyectos_count'=>$total-$con_proyectos
        ]);
    }

    /**
     * @Route("/escuela/proyectos", name="estadistica_escuela_proyectos")
     */
    public function escuelasProyectos(Request $request, PaginatorInterface $paginator)
    {
        //PAGINANDO CONSULTAS SQL
        $query="Select * FROM escuelas_con_proyecto_view";
        $query2="SELECT * FROM total_escuelas_view";
        $total=$this->prepareDatabaseQuery($query2)[0]["count"];
        $escuelas=$this->preparePaginateDatabaseQuery($query,$request,$paginator);
        $con_proyectos=$escuelas->getTotalItemCount();

        return $this->render('estadistica/escuelaproyectos.html.twig', [
            'escuelas' => $escuelas,
            'proyectos_count'=>$con_proyectos,
            'withoutproyectos_count'=>$total-$con_proyectos
        ]);
    }


    /**
     * @Route("/plantel/sanitario", name="estadistica_plantel_sin_sanitarios", methods={"GET"})
     */
    public function plantelSinSanitario(Request $request, PaginatorInterface $paginator): Response
    {
        $query = "Select * from planteles_sin_sanitarios_view";

        return $this->render('estadistica/plantelsinsanitario.html.twig', [
            'plantels' => $this->preparePaginateDatabaseQuery($query,$request,$paginator),
        ]);
    }

    /**
     * @Route("/plantel/biblioteca", name="estadistica_plantel_sin_biblioteca", methods={"GET"})
     */
    public function plantelSinBiblioteca(Request $request, PaginatorInterface $paginator): Response
    {
        $query = "Select * from planteles_sin_bibliotecas_view";

        return $this->render('estadistica/plantelsinbiblioteca.html.twig', [
            'plantels' => $this->preparePaginateDatabaseQuery($query,$request,$paginator),
        ]);
    }

    /**
     * @Route("/plantel/aguapotable", name="estadistica_plantel_sin_aguapotable", methods={"GET"})
     */
    public function plantelSinAguapotable(Request $request, PaginatorInterface $paginator): Response
    {
        $query = "Select * from planteles_sin_aguapotable_view";

        return $this->render('estadistica/plantelsinaguapotable.html.twig', [
            'plantels' => $this->preparePaginateDatabaseQuery($query,$request,$paginator),
        ]);
    }

    /**
     * @Route("/plantel/drenaje", name="estadistica_plantel_sin_drenaje", methods={"GET"})
     */
    public function plantelSinDrenaje(Request $request, PaginatorInterface $paginator): Response
    {
        $query = "Select * from planteles_sin_drenaje_view";

        return $this->render('estadistica/plantelsindrenaje.html.twig', [
            'plantels' => $this->preparePaginateDatabaseQuery($query,$request,$paginator),
        ]);
    }

    /**
     * @Route("/plantel/electricidad", name="estadistica_plantel_sin_electricidad", methods={"GET"})
     */
    public function plantelSinElectricidad(Request $request, PaginatorInterface $paginator): Response
    {
        $query = "Select * from planteles_sin_electricidad_view";

        return $this->render('estadistica/plantelsinelectricidad.html.twig', [
            'plantels' => $this->preparePaginateDatabaseQuery($query,$request,$paginator),
        ]);
    }

    /**
     * @Route("/plantel/internet", name="estadistica_plantel_sin_internet", methods={"GET"})
     */
    public function plantelInternet(Request $request, PaginatorInterface $paginator): Response
    {
        $query = "Select * from planteles_sin_internet_view";

        return $this->render('estadistica/plantelsininternet.html.twig', [
            'plantels' => $this->preparePaginateDatabaseQuery($query,$request,$paginator),
        ]);
    }

    /**
     * Datos para gráficos Chart.js (radial, dona índice, barras).
     *
     * @param array<string, mixed> $riesgo
     *
     * @return array{radar: array{labels: array<int, string>, data: array<int, float>}, gauge: ?array{lleno: float, vacio: float}, barras: array{labels: array<int, string>, data: array<int, float>}}
     */
    private function buildRiesgoChartsPayload(array $riesgo): array
    {
        $labels = [];
        $data = [];
        foreach ($riesgo['factores'] as $f) {
            if (!isset($f['ratio_pct']) || null === $f['ratio_pct']) {
                continue;
            }
            $labels[] = 'proyecto' === $f['tipo']
                ? 'Sin proyecto'
                : $this->shortLabelFactor((string) $f['descripcion']);
            $data[] = (float) $f['ratio_pct'];
        }

        $gauge = null;
        if (null !== ($riesgo['indice'] ?? null)) {
            $lleno = (float) $riesgo['indice'];
            $gauge = [
                'lleno' => $lleno,
                'vacio' => round(max(0.0, 100 - $lleno), 1),
            ];
        }

        return [
            'radar' => ['labels' => $labels, 'data' => $data],
            'gauge' => $gauge,
            'barras' => ['labels' => $labels, 'data' => $data],
        ];
    }

    private function shortLabelFactor(string $descripcion): string
    {
        $descripcion = preg_replace('/^Sin\s+/iu', '', $descripcion) ?? $descripcion;
        if (\strlen($descripcion) > 26) {
            return substr($descripcion, 0, 24).'…';
        }

        return $descripcion;
    }

    /**
     * @return array<int, array{clave: string, label: string, ruta: string, total: ?int}>
     */
    private function carenciasIndicadores(): array
    {
        return [
            ['clave' => 'sanitarios', 'label' => 'Sin sanitarios', 'ruta' => 'estadistica_plantel_sin_sanitarios', 'total' => $this->safeCountView('planteles_sin_sanitarios_view')],
            ['clave' => 'biblioteca', 'label' => 'Sin biblioteca', 'ruta' => 'estadistica_plantel_sin_biblioteca', 'total' => $this->safeCountView('planteles_sin_bibliotecas_view')],
            ['clave' => 'agua', 'label' => 'Sin agua potable', 'ruta' => 'estadistica_plantel_sin_aguapotable', 'total' => $this->safeCountView('planteles_sin_aguapotable_view')],
            ['clave' => 'drenaje', 'label' => 'Sin drenaje', 'ruta' => 'estadistica_plantel_sin_drenaje', 'total' => $this->safeCountView('planteles_sin_drenaje_view')],
            ['clave' => 'electricidad', 'label' => 'Sin electricidad', 'ruta' => 'estadistica_plantel_sin_electricidad', 'total' => $this->safeCountView('planteles_sin_electricidad_view')],
            ['clave' => 'internet', 'label' => 'Sin internet', 'ruta' => 'estadistica_plantel_sin_internet', 'total' => $this->safeCountView('planteles_sin_internet_view')],
        ];
    }

    private function preparePaginateDatabaseQuery($query,$request,$paginator){
        $em = $this->getDoctrine()->getManager();
        $db = $em->getConnection();
        $stmt = $db->prepare($query);
        $params = array();
        $stmt->execute($params);
        $aux=$stmt->fetchAll();
        //$request=$this->get('request_stack')->getCurrentRequest();
        $result = $paginator->paginate(
            $aux,
            $request->query->getInt('page', 1),
            $this->getParameter('knp_num_items_per_page')
        );
        return $result;
    }

    private function prepareDatabaseQuery($query){
        $em = $this->getDoctrine()->getManager();
        $db = $em->getConnection();
        $stmt = $db->prepare($query);
        $params = array();
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    private function countEntities($em, string $entityClass): int
    {
        return (int) $em->getRepository($entityClass)
            ->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return array{total: ?int, con: ?int, sin: ?int}
     */
    private function snapshotProyectoPlanteles(): array
    {
        $total = $this->safeTotalColumn('total_planteles_view');
        $con = $this->safeCountView('planteles_con_proyecto_view');
        $sin = null;
        if (null !== $total && null !== $con) {
            $sin = max(0, $total - $con);
        }

        return ['total' => $total, 'con' => $con, 'sin' => $sin];
    }

    /**
     * @return array{total: ?int, con: ?int, sin: ?int}
     */
    private function snapshotProyectoEscuelas(): array
    {
        $total = $this->safeTotalColumn('total_escuelas_view');
        $con = $this->safeCountView('escuelas_con_proyecto_view');
        $sin = null;
        if (null !== $total && null !== $con) {
            $sin = max(0, $total - $con);
        }

        return ['total' => $total, 'con' => $con, 'sin' => $sin];
    }

    private function safeTotalColumn(string $view): ?int
    {
        try {
            $rows = $this->prepareDatabaseQuery('SELECT * FROM '.$view.' LIMIT 1');
            if (!isset($rows[0]['count'])) {
                return null;
            }

            return (int) $rows[0]['count'];
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function safeCountView(string $view): ?int
    {
        try {
            $rows = $this->prepareDatabaseQuery('SELECT COUNT(*) AS c FROM '.$view);

            return isset($rows[0]['c']) ? (int) $rows[0]['c'] : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @param callable(resource):void $writer
     */
    private function csvStreamResponse(callable $writer, string $filename): StreamedResponse
    {
        $response = new StreamedResponse(function () use ($writer): void {
            $out = fopen('php://output', 'wb');
            if (false !== $out) {
                fwrite($out, "\xEF\xBB\xBF");
                $writer($out);
                fclose($out);
            }
        });
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $safe = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $filename) ?: 'export.csv';
        $response->headers->set('Content-Disposition', 'attachment; filename="'.$safe.'"');

        return $response;
    }

}
