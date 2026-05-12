<?php

namespace App\Service;

/**
 * Índice agregado de riesgo institucional (0–100) a partir de indicadores ya expuestos por vistas SQL.
 * Las ratios por carencia son / total de planteles (aprox. cobertura de exposición; pueden solaparse entre sí).
 */
final class RiesgoInstitucionalService
{
    private const UMBRAL_BAJO = 33;
    private const UMBRAL_ALTO = 66;

    /** Peso del factor “sin proyecto” en planteles cuando hay datos de proyecto y de carencias */
    private const PESO_PROYECTO = 0.28;

    /** Peso del bloque de carencias (promedio de ratios) */
    private const PESO_CARENCIAS = 0.72;

    /**
     * @param array{total: ?int, con: ?int, sin: ?int} $proyectoPlantel
     * @param array<int, array{clave: string, label: string, ruta: string, total: ?int}> $carencias
     *
     * @return array{
     *   indice: ?float,
     *   nivel: 'bajo'|'medio'|'alto'|'indeterminado',
     *   etiqueta_nivel: string,
     *   factores: array<int, array{tipo: string, descripcion: string, ratio_pct: ?float, detalle: string}>,
     *   recomendaciones: array<int, string>
     * }
     */
    public function evaluar(array $proyectoPlantel, array $carencias): array
    {
        $totalPlanteles = $proyectoPlantel['total'] ?? null;
        if (null === $totalPlanteles || $totalPlanteles <= 0) {
            return $this->indeterminado();
        }

        $factores = [];
        $ratioProyecto = null;
        if (isset($proyectoPlantel['sin']) && null !== $proyectoPlantel['sin']) {
            $ratioProyecto = min(1.0, max(0.0, $proyectoPlantel['sin'] / $totalPlanteles));
            $factores[] = [
                'tipo' => 'proyecto',
                'descripcion' => 'Planteles sin proyecto asociado',
                'ratio_pct' => round(100 * $ratioProyecto, 1),
                'detalle' => sprintf('%d de %d planteles', (int) $proyectoPlantel['sin'], $totalPlanteles),
            ];
        }

        $ratiosCarencia = [];
        foreach ($carencias as $c) {
            $n = $c['total'] ?? null;
            if (null === $n) {
                $factores[] = [
                    'tipo' => 'carencia',
                    'descripcion' => $c['label'],
                    'ratio_pct' => null,
                    'detalle' => 'Sin dato de vista',
                ];

                continue;
            }
            $r = min(1.0, max(0.0, $n / $totalPlanteles));
            $ratiosCarencia[] = $r;
            $factores[] = [
                'tipo' => 'carencia',
                'descripcion' => $c['label'],
                'ratio_pct' => round(100 * $r, 1),
                'detalle' => sprintf('%d planteles', $n),
            ];
        }

        $meanCarencias = \count($ratiosCarencia) > 0 ? array_sum($ratiosCarencia) / \count($ratiosCarencia) : null;

        $indice = null;
        if (null !== $ratioProyecto && null !== $meanCarencias) {
            $indice = 100 * (self::PESO_PROYECTO * $ratioProyecto + self::PESO_CARENCIAS * $meanCarencias);
        } elseif (null !== $meanCarencias) {
            $indice = 100 * $meanCarencias;
        } elseif (null !== $ratioProyecto) {
            $indice = 100 * $ratioProyecto;
        }

        if (null === $indice) {
            return $this->indeterminado();
        }

        $indice = round(min(100, max(0, $indice)), 1);
        $nivel = $this->clasificarNivel($indice);

        return [
            'indice' => $indice,
            'nivel' => $nivel,
            'etiqueta_nivel' => $this->etiquetaNivel($nivel),
            'factores' => $factores,
            'recomendaciones' => $this->recomendaciones($nivel, $ratioProyecto, $meanCarencias),
        ];
    }

    private function clasificarNivel(float $indice): string
    {
        if ($indice < self::UMBRAL_BAJO) {
            return 'bajo';
        }
        if ($indice < self::UMBRAL_ALTO) {
            return 'medio';
        }

        return 'alto';
    }

    private function etiquetaNivel(string $nivel): string
    {
        switch ($nivel) {
            case 'bajo':
                return 'Riesgo bajo';
            case 'medio':
                return 'Riesgo medio';
            case 'alto':
                return 'Riesgo alto';
            default:
                return 'Sin clasificar';
        }
    }

    private function recomendaciones(string $nivel, ?float $ratioProyecto, ?float $meanCarencias): array
    {
        $out = [];
        if ('alto' === $nivel) {
            $out[] = 'Priorizar atención en infraestructura básica y seguimiento presupuestario en los planteles más expuestos.';
        }
        if ('medio' === $nivel) {
            $out[] = 'Mantener seguimiento trimestral y focalizar recursos en las carencias con mayor incidencia relativa.';
        }
        if ('bajo' === $nivel) {
            $out[] = 'Consolidar buenas prácticas y usar el mapa para detectar focalizaciones locales.';
        }
        if (null !== $ratioProyecto && $ratioProyecto >= 0.25) {
            $out[] = 'Alta proporción de planteles sin proyecto: revisar cartera de intervenciones y formalización de planes de trabajo.';
        }
        if (null !== $meanCarencias && $meanCarencias >= 0.35) {
            $out[] = 'Promedio elevado de carencias por plantel: conviene cruzar con diagnósticos y rendiciones para priorizar inversiones.';
        }

        return $out;
    }

    private function indeterminado(): array
    {
        return [
            'indice' => null,
            'nivel' => 'indeterminado',
            'etiqueta_nivel' => 'Indeterminado',
            'factores' => [],
            'recomendaciones' => ['No hay total de planteles o datos suficientes para calcular el índice. Verifique las vistas estadísticas.'],
        ];
    }
}
