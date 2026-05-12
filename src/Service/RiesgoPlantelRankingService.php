<?php

namespace App\Service;

use App\Entity\Plantel;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Priorización por plantel según número de “banderas” (carencias en vistas + sin proyecto).
 * Las vistas deben exponer columna id (identificador del plantel).
 */
final class RiesgoPlantelRankingService
{
    /** @var Connection */
    private $connection;

    /** @var ManagerRegistry */
    private $registry;

    /** @var array<string, string> vista sql => etiqueta corta */
    private const VISTAS_CARENCIA = [
        'planteles_sin_sanitarios_view' => 'Sin sanitarios',
        'planteles_sin_bibliotecas_view' => 'Sin biblioteca',
        'planteles_sin_aguapotable_view' => 'Sin agua potable',
        'planteles_sin_drenaje_view' => 'Sin drenaje',
        'planteles_sin_electricidad_view' => 'Sin electricidad',
        'planteles_sin_internet_view' => 'Sin internet',
    ];

    public function __construct(Connection $connection, ManagerRegistry $registry)
    {
        $this->connection = $connection;
        $this->registry = $registry;
    }

    /**
     * @return array<int, array{id: int, nombre: string, puntos: int, factores: array<int, string>}>
     */
    public function ranking(): array
    {
        $em = $this->registry->getManager();
        $rows = $em->getRepository(Plantel::class)
            ->createQueryBuilder('p')
            ->select('p.id', 'p.nombre')
            ->orderBy('p.nombre', 'ASC')
            ->getQuery()
            ->getArrayResult();

        /** @var array<int, array{id: int, nombre: string, puntos: int, factores: array<int, string>}> $tabla */
        $tabla = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $tabla[$id] = [
                'id' => $id,
                'nombre' => (string) $row['nombre'],
                'puntos' => 0,
                'factores' => [],
            ];
        }

        foreach (self::VISTAS_CARENCIA as $vista => $etiqueta) {
            foreach ($this->idsDesdeVista($vista) as $pid) {
                if (!isset($tabla[$pid])) {
                    continue;
                }
                ++$tabla[$pid]['puntos'];
                $tabla[$pid]['factores'][] = $etiqueta;
            }
        }

        $conProyecto = array_flip($this->idsDesdeVista('planteles_con_proyecto_view'));
        foreach ($tabla as $id => &$info) {
            if (!isset($conProyecto[$id])) {
                ++$info['puntos'];
                $info['factores'][] = 'Sin proyecto registrado';
            }
        }
        unset($info);

        $lista = array_values($tabla);
        usort($lista, static function (array $a, array $b): int {
            return $b['puntos'] <=> $a['puntos'];
        });

        return $lista;
    }

    /**
     * @return array<int, int> lista de ids de plantel
     */
    private function idsDesdeVista(string $vista): array
    {
        try {
            /** @var array<int, array<string, mixed>> $filas */
            $filas = $this->connection->fetchAll('SELECT DISTINCT id FROM '.$vista);

            return array_values(array_unique(array_map(static function ($f) {
                return (int) $f['id'];
            }, $filas)));
        } catch (\Throwable $e) {
            return [];
        }
    }
}
