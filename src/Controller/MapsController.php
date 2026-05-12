<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use App\Entity\DiagnosticoPlantel;
use App\Entity\Escuela;
use App\Form\MapsType;
use Prodocente\Entity\Curso;
use Prodocente\Entity\CursoPlantel;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @Route("/maps")
 */
class MapsController extends AbstractController
{
    /**
     * @Route("/", name="maps_index",options={"expose"=true})
     */
    public function index(Request $request)
    {
        $estados = $this->obtenerEstados();
        $form = $this->createForm(MapsType::class, [], ['estados' => $estados, 'action' => $this->generateUrl('maps_index')]);
        $form->handleRequest($request);

        if ($request->isXmlHttpRequest()) {
            $maps = $request->request->get('maps');
            if (!\is_array($maps) || !isset($maps['estado']) || '' === trim((string) $maps['estado'])) {
                return $this->json(['error' => 'Seleccione un estado', 'mapa' => null, 'estadistica' => []], 400);
            }

            $estado = (string) $maps['estado'];
            $municipio = isset($maps['municipio']) ? (string) $maps['municipio'] : '';
            $escuela = isset($maps['escuela']) ? trim((string) $maps['escuela']) : '';

            $conn = $this->getDoctrine()->getConnection();
            $conn->connect();
            try {
                [$nomEntGis, $nomMunGis] = $this->resolverEtiquetasParaMapa($conn, $estado, $municipio);
                $mapRow = $conn->fetchAssoc(
                    'SELECT public.mapa(?, ?, ?) AS mapa',
                    [$nomEntGis, $nomMunGis, $escuela]
                );
                $mapa = $mapRow['mapa'] ?? null;
                $estadistica = $this->obtenerEstadistica($conn, $nomEntGis, $nomMunGis);

                $filtrosDiag = $this->extraerFiltrosDiagnosticoPlantel(\is_array($maps) ? $maps : []);
                if ($filtrosDiag !== []) {
                    $mapa = $this->filtrarGeojsonPorDiagnosticoPlantel($mapa, $filtrosDiag);
                }

                $cursoId = 0;
                if (\is_array($maps) && isset($maps['curso_prodocente']) && '' !== (string) $maps['curso_prodocente']) {
                    $cursoId = (int) $maps['curso_prodocente'];
                }
                if ($cursoId > 0) {
                    $mapa = $this->filtrarGeojsonPorCursoProdocente($mapa, $cursoId);
                }

                return $this->json(['mapa' => $mapa, 'estadistica' => $estadistica]);
            } finally {
                $conn->close();
            }
        }

        return $this->render('maps/index.html.twig', [
            'form' => $form->createView()
        ]);
    }

    /**
     * @Route("/findBycctt", name="maps_findBycctt",options={"expose"=true})
     */
    public function findBycctt(Request $request)
    {
        if (!$request->isXmlHttpRequest() || !$request->request->has('cctt'))
            throw $this->createAccessDeniedException();

        $cctt = $request->request->get('cctt');
        $consulta="select nom_ent as estado, nom_cct as nombre, nom_mun as municipio, cct as clave from gis.escuela where cctt ='".$cctt."' LIMIT 1";
        $result = ['nombre' => 'Undefined', 'estado' => 'Undefined', 'municipio' => 'Undefined'];

        $query_result=$this->executeQuery($consulta);
        $id_plantel=null;
        if (!empty($query_result)) {
            $result['nombre'] = $query_result[0]['nombre'];
            $result['estado'] = $query_result[0]['estado'];
            $result['municipio'] = $query_result[0]['municipio'];
            $em=$this->getDoctrine()->getManager();
            
            $escuela=$em->getRepository(Escuela::class)->findOneBy(['ccts'=>$query_result[0]['clave']]);
            if (null!=$escuela)
                $id_plantel=$escuela->getPlantel()->getId();
        }

        return $this->render('maps/info_plantel.html.twig', ['plantel' => $result,'id'=>$id_plantel]);
    }

    private function obtenerEstados()
    {
        $conn = $this->getDoctrine()->getConnection();
        $conn->connect();
        try {
            if ($this->sepomexCatalogTieneDatos($conn)) {
                return $conn->fetchAll('SELECT DISTINCT d_estado AS nombre FROM gis.sepomex_municipio ORDER BY d_estado ASC');
            }

            return $conn->fetchAll('SELECT DISTINCT e.nom_ent AS nombre FROM gis.escuela AS e ORDER BY e.nom_ent ASC');
        } finally {
            $conn->close();
        }
    }

    /**
     * @Route("/{estado}/findByEstado", name="maps_municipio_findby_estado",options={"expose"=true})
     */
    public function obtenerMunicipios(Request $request, $estado)
    {
        if (!$request->isXmlHttpRequest()) {
            throw $this->createAccessDeniedException();
        }

        $conn = $this->getDoctrine()->getConnection();
        $conn->connect();
        try {
            if ($this->sepomexCatalogTieneDatos($conn)) {
                $filas = $conn->fetchAll(
                    'SELECT DISTINCT d_mnpio AS nombre FROM gis.sepomex_municipio WHERE d_estado = ? ORDER BY d_mnpio ASC',
                    [$estado]
                );

                return $this->json($filas);
            }

            $sql = 'SELECT array_to_json(array_agg(data)) FROM (
                  SELECT DISTINCT(e.nom_mun) AS nombre FROM gis.escuela AS e
                  WHERE e.nom_ent = ? ORDER BY e.nom_mun ASC) AS data';
            $filas = $conn->fetchAll($sql, [$estado]);

            $raw = isset($filas[0]) ? reset($filas[0]) : null;
            if ($raw === null || $raw === '') {
                return $this->json([]);
            }

            $lista = json_decode($raw, true);

            return $this->json(\is_array($lista) ? $lista : []);
        } finally {
            $conn->close();
        }
    }

    /**
     * Catálogo SEPOMEX (CPdescarga): d_estado/d_mnpio alineados con nom_ent/nom_mun.
     */
    private function sepomexCatalogTieneDatos(\Doctrine\DBAL\Connection $conn): bool
    {
        try {
            return (int) $conn->fetchColumn('SELECT COUNT(*) FROM gis.sepomex_municipio') > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function executeQuery($query)
    {
        $conn = $this->getDoctrine()->getConnection();

        $conn->connect();
        if (!$conn->isConnected())
            throw new \Exception('No se puedo establecer la conexión al servidor de mapas');
        $result = $conn->fetchAll($query);
        $conn->close();
        return $result;
    }

    /**
     * Convierte etiquetas del formulario (p. ej. SEPOMEX "Ciudad de México") a nom_ent/nom_mun de gis.escuela.
     */
    private function resolverEtiquetasParaMapa(Connection $conn, string $estadoEtiqueta, string $municipioEtiqueta): array
    {
        $nomEnt = $this->resolverNomEntParaMapa($conn, $estadoEtiqueta);
        $nomMun = '';
        if ('' !== trim($municipioEtiqueta)) {
            $resuelto = $this->resolverNomMunParaMapa($conn, $estadoEtiqueta, $municipioEtiqueta);
            $nomMun = null !== $resuelto ? $resuelto : $municipioEtiqueta;
        }

        return [$nomEnt, $nomMun];
    }

    private function resolverNomEntParaMapa(Connection $conn, string $estadoEtiqueta): string
    {
        if ($this->sepomexCatalogTieneDatos($conn)) {
            $ceRaw = $conn->fetchColumn(
                'SELECT c_estado FROM gis.sepomex_municipio WHERE d_estado = ? LIMIT 1',
                [$estadoEtiqueta]
            );
            if (false !== $ceRaw && null !== $ceRaw && '' !== (string) $ceRaw) {
                $entidadPad = str_pad((string) (int) $ceRaw, 2, '0', STR_PAD_LEFT);
                $nomDesdeClave = $conn->fetchColumn(
                    'SELECT nom_ent FROM gis.escuela WHERE entidad = ? LIMIT 1',
                    [$entidadPad]
                );
                if (false !== $nomDesdeClave && null !== $nomDesdeClave && '' !== (string) $nomDesdeClave) {
                    return (string) $nomDesdeClave;
                }
            }
        }

        $existe = $conn->fetchColumn(
            'SELECT nom_ent FROM gis.escuela WHERE nom_ent = ? LIMIT 1',
            [$estadoEtiqueta]
        );

        return false !== $existe && null !== $existe ? (string) $existe : $estadoEtiqueta;
    }

    private function resolverNomMunParaMapa(Connection $conn, string $estadoEtiqueta, string $municipioEtiqueta): ?string
    {
        if (!$this->sepomexCatalogTieneDatos($conn)) {
            return null;
        }

        $fila = $conn->fetchAssoc(
            'SELECT c_estado, c_mnpio FROM gis.sepomex_municipio WHERE d_estado = ? AND d_mnpio = ? LIMIT 1',
            [$estadoEtiqueta, $municipioEtiqueta]
        );
        if (empty($fila)) {
            return null;
        }

        $ce = isset($fila['c_estado']) ? (int) $fila['c_estado'] : null;
        $cm = isset($fila['c_mnpio']) ? (int) $fila['c_mnpio'] : null;
        if (null === $ce || null === $cm) {
            return null;
        }

        $entidadPad = str_pad((string) $ce, 2, '0', STR_PAD_LEFT);
        $municipioPad = str_pad((string) $cm, 3, '0', STR_PAD_LEFT);

        $nom = $conn->fetchColumn(
            'SELECT nom_mun FROM gis.escuela WHERE entidad = ? AND municipio = ? LIMIT 1',
            [$entidadPad, $municipioPad]
        );

        return false !== $nom && null !== $nom ? (string) $nom : null;
    }

    private function obtenerEstadistica(Connection $conn, string $estado, string $municipio): array
    {
        $funciones = ['numero_aulas_gis', 'numero_aulas_medios_gis', 'numero_barda_gis', 'numero_bibliotecas_gis',
            'numero_canchas_deportivas_gis', 'numero_oficinas_gis', 'numero_patio_gis', 'numero_sanitarios_gis',
            'planteles_con_proyecto_gis', 'planteles_sin_agua_potable_gis', 'planteles_sin_drenaje_gis',
            'planteles_sin_energia_electrica_gis', 'planteles_sin_internet_gis', 'planteles_sin_telefono_gis'];
        $resultado = [];
        foreach ($funciones as $funcion) {
            $fila = $conn->fetchAssoc("SELECT public.$funcion(?, ?) AS resultado", [$estado, $municipio]);
            $resultado[$funcion] = isset($fila['resultado']) ? $fila['resultado'] : null;
        }

        return $resultado;
    }

    /**
     * @param array<string, string> $filtros clave maps (ej. diag_aguapotable) => '0'|'1'
     */
    private function extraerFiltrosDiagnosticoPlantel(array $maps): array
    {
        $claves = [
            'diag_numjequipocomputo',
            'diag_numaulascomputo',
            'diag_numerolaboratorios',
            'diag_aguapotable',
            'diag_drenaje',
            'diag_energiaelectrica',
            'diag_internet',
            'diag_telefono',
        ];
        $out = [];
        foreach ($claves as $ck) {
            if (!isset($maps[$ck])) {
                continue;
            }
            $v = (string) $maps[$ck];
            if ('0' === $v || '1' === $v) {
                $out[$ck] = $v;
            }
        }

        return $out;
    }

    /**
     * Deja en el GeoJSON solo escuelas cuyo plantel tenga un diagnóstico (el más reciente) que cumpla los filtros.
     *
     * @param array<string, string> $filtros
     */
    private function filtrarGeojsonPorDiagnosticoPlantel(?string $mapaGeoJson, array $filtros): ?string
    {
        if ($filtros === [] || $mapaGeoJson === null || '' === trim($mapaGeoJson)) {
            return $mapaGeoJson;
        }

        $data = json_decode($mapaGeoJson, true);
        if (!\is_array($data) || empty($data['features']) || !\is_array($data['features'])) {
            return $mapaGeoJson;
        }

        $clavesEscuela = [];
        foreach ($data['features'] as $feature) {
            if (!\is_array($feature)) {
                continue;
            }
            $props = isset($feature['properties']) && \is_array($feature['properties']) ? $feature['properties'] : [];
            $clave = $this->extraerClaveEscuelaDesdePropiedadesGis($props);
            if ('' !== $clave) {
                $clavesEscuela[$clave] = true;
            }
        }

        $listaClaves = array_keys($clavesEscuela);
        if ($listaClaves === []) {
            return $mapaGeoJson;
        }

        $em = $this->getDoctrine()->getManager();
        $escuelas = $em->getRepository(Escuela::class)->createQueryBuilder('e')
            ->select('e', 'p')
            ->join('e.plantel', 'p')
            ->where('e.ccts IN (:ccts)')
            ->setParameter('ccts', $listaClaves)
            ->getQuery()
            ->getResult();

        $cctsAPlantelId = [];
        foreach ($escuelas as $escuela) {
            if (!$escuela instanceof Escuela) {
                continue;
            }
            $cctsAPlantelId[$escuela->getCcts()] = $escuela->getPlantel()->getId();
        }

        $plantelIds = array_values(array_unique(array_values($cctsAPlantelId)));
        $diagnosticoPorPlantel = [];
        if ($plantelIds !== []) {
            $diagnosticos = $em->createQuery(
                'SELECT d FROM App\Entity\DiagnosticoPlantel d JOIN d.plantel p WHERE p.id IN (:pids) ORDER BY d.fecha DESC, d.id DESC'
            )->setParameter('pids', $plantelIds)->getResult();
            foreach ($diagnosticos as $diag) {
                if (!$diag instanceof DiagnosticoPlantel) {
                    continue;
                }
                $pid = $diag->getPlantel()->getId();
                if (!isset($diagnosticoPorPlantel[$pid])) {
                    $diagnosticoPorPlantel[$pid] = $diag;
                }
            }
        }

        $nuevasFeatures = [];
        foreach ($data['features'] as $feature) {
            if (!\is_array($feature)) {
                continue;
            }
            $props = isset($feature['properties']) && \is_array($feature['properties']) ? $feature['properties'] : [];
            $clave = $this->extraerClaveEscuelaDesdePropiedadesGis($props);
            if ('' === $clave || !isset($cctsAPlantelId[$clave])) {
                continue;
            }
            $pid = $cctsAPlantelId[$clave];
            $diag = $diagnosticoPorPlantel[$pid] ?? null;
            if (!$this->diagnosticoCumpleFiltros($diag, $filtros)) {
                continue;
            }
            $nuevasFeatures[] = $feature;
        }

        $data['features'] = $nuevasFeatures;

        return json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Filtra el GeoJSON a escuelas cuyo plantel esté asociado al curso en prodocente (curso_plantel).
     */
    private function filtrarGeojsonPorCursoProdocente(?string $mapaGeoJson, int $cursoId): ?string
    {
        if ($cursoId < 1 || $mapaGeoJson === null || '' === trim($mapaGeoJson)) {
            return $mapaGeoJson;
        }

        $data = json_decode($mapaGeoJson, true);
        if (!\is_array($data) || empty($data['features']) || !\is_array($data['features'])) {
            return $mapaGeoJson;
        }

        try {
            $emP = $this->getDoctrine()->getManager('prodocente');
            $filas = $emP->getRepository(CursoPlantel::class)->createQueryBuilder('cp')
                ->select('cp.plantelId')
                ->where('cp.curso = :curso')
                ->setParameter('curso', $emP->getReference(Curso::class, $cursoId))
                ->getQuery()
                ->getArrayResult();
        } catch (\Throwable $e) {
            return $mapaGeoJson;
        }

        $allowedPlantelIds = [];
        foreach ($filas as $fila) {
            $pid = null;
            if (isset($fila['plantelId'])) {
                $pid = (int) $fila['plantelId'];
            } elseif (isset($fila[0])) {
                $pid = (int) $fila[0];
            }
            if (null !== $pid && $pid > 0) {
                $allowedPlantelIds[$pid] = true;
            }
        }
        if ($allowedPlantelIds === []) {
            $data['features'] = [];

            return json_encode($data, JSON_UNESCAPED_UNICODE);
        }

        $clavesEscuela = [];
        foreach ($data['features'] as $feature) {
            if (!\is_array($feature)) {
                continue;
            }
            $props = isset($feature['properties']) && \is_array($feature['properties']) ? $feature['properties'] : [];
            $clave = $this->extraerClaveEscuelaDesdePropiedadesGis($props);
            if ('' !== $clave) {
                $clavesEscuela[$clave] = true;
            }
        }

        $listaClaves = array_keys($clavesEscuela);
        if ($listaClaves === []) {
            return $mapaGeoJson;
        }

        $em = $this->getDoctrine()->getManager();
        $escuelas = $em->getRepository(Escuela::class)->createQueryBuilder('e')
            ->select('e', 'p')
            ->join('e.plantel', 'p')
            ->where('e.ccts IN (:ccts)')
            ->setParameter('ccts', $listaClaves)
            ->getQuery()
            ->getResult();

        $cctsAPlantelId = [];
        foreach ($escuelas as $escuela) {
            if (!$escuela instanceof Escuela) {
                continue;
            }
            $cctsAPlantelId[$escuela->getCcts()] = $escuela->getPlantel()->getId();
        }

        $nuevasFeatures = [];
        foreach ($data['features'] as $feature) {
            if (!\is_array($feature)) {
                continue;
            }
            $props = isset($feature['properties']) && \is_array($feature['properties']) ? $feature['properties'] : [];
            $clave = $this->extraerClaveEscuelaDesdePropiedadesGis($props);
            if ('' === $clave || !isset($cctsAPlantelId[$clave])) {
                continue;
            }
            $pid = $cctsAPlantelId[$clave];
            if (!isset($allowedPlantelIds[$pid])) {
                continue;
            }
            $nuevasFeatures[] = $feature;
        }

        $data['features'] = $nuevasFeatures;

        return json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    private function extraerClaveEscuelaDesdePropiedadesGis(array $properties): string
    {
        foreach (['cctt', 'cct', 'clave', 'CCTT', 'CCT', 'CLAVE'] as $k) {
            if (isset($properties[$k]) && '' !== trim((string) $properties[$k])) {
                return trim((string) $properties[$k]);
            }
        }

        return '';
    }

    /**
     * @param array<string, string> $filtros
     */
    private function diagnosticoCumpleFiltros(?DiagnosticoPlantel $diagnostico, array $filtros): bool
    {
        if (null === $diagnostico) {
            return false;
        }

        $mapaCamposBool = [
            'diag_aguapotable' => 'aguapotable',
            'diag_drenaje' => 'drenaje',
            'diag_energiaelectrica' => 'energiaelectrica',
            'diag_internet' => 'internet',
            'diag_telefono' => 'telefono',
        ];
        $mapaCamposConteo = [
            'diag_numjequipocomputo' => 'numjequipocomputo',
            'diag_numaulascomputo' => 'numaulascomputo',
            'diag_numerolaboratorios' => 'numerolaboratorios',
        ];

        foreach ($filtros as $claveForm => $valorEsperado) {
            if (isset($mapaCamposConteo[$claveForm])) {
                $prop = $mapaCamposConteo[$claveForm];
                $getter = 'get'.ucfirst($prop);
                if (!\is_callable([$diagnostico, $getter])) {
                    return false;
                }
                /** @var int|null $actual */
                $actual = $diagnostico->$getter();
                $n = null === $actual ? 0 : (int) $actual;
                $quiereAlMenosUno = '1' === $valorEsperado;
                if ($quiereAlMenosUno) {
                    if ($n < 1) {
                        return false;
                    }
                } elseif ($n >= 1) {
                    return false;
                }
                continue;
            }
            if (!isset($mapaCamposBool[$claveForm])) {
                continue;
            }
            $prop = $mapaCamposBool[$claveForm];
            $getter = 'get'.ucfirst($prop);
            if (!\is_callable([$diagnostico, $getter])) {
                return false;
            }
            $actual = $diagnostico->$getter();
            $esperadoBool = '1' === $valorEsperado;
            if ((bool) $actual !== $esperadoBool) {
                return false;
            }
        }

        return true;
    }

}
