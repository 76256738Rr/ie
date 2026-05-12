<?php

namespace App\Service;

/**
 * Persiste snapshots del análisis de riesgo en var/riesgo_historico/ (sin migraciones).
 * Un archivo por día (última ejecución del día) + líneas append en series.jsonl.
 */
final class RiesgoHistoricoService
{
    /** @var string */
    private $directorio;

    public function __construct(string $projectDir)
    {
        $this->directorio = $projectDir.\DIRECTORY_SEPARATOR.'var'.\DIRECTORY_SEPARATOR.'riesgo_historico';
    }

    /**
     * @param array<string, mixed> $riesgo resultado de RiesgoInstitucionalService::evaluar()
     */
    public function registrar(array $riesgo): void
    {
        if (!is_dir($this->directorio) && !@mkdir($this->directorio, 0775, true) && !is_dir($this->directorio)) {
            return;
        }

        $ahora = new \DateTimeImmutable('now');
        $payload = [
            'instante' => $ahora->format(\DATE_ATOM),
            'indice' => $riesgo['indice'],
            'nivel' => $riesgo['nivel'],
            'etiqueta_nivel' => $riesgo['etiqueta_nivel'],
        ];

        $dia = $ahora->format('Y-m-d');
        file_put_contents(
            $this->directorio.\DIRECTORY_SEPARATOR.$dia.'.json',
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        file_put_contents(
            $this->directorio.\DIRECTORY_SEPARATOR.'series.jsonl',
            json_encode($payload, JSON_UNESCAPED_UNICODE)."\n",
            FILE_APPEND | LOCK_EX
        );
    }

    /**
     * Últimas N líneas parseadas de series.jsonl (más recientes al final).
     *
     * @return array<int, array<string, mixed>>
     */
    public function ultimasSeries(int $limite = 30): array
    {
        $archivo = $this->directorio.\DIRECTORY_SEPARATOR.'series.jsonl';
        if (!is_readable($archivo)) {
            return [];
        }

        $lineas = file($archivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $lineas = \array_slice($lineas, -$limite);
        $out = [];
        foreach ($lineas as $ln) {
            $decoded = json_decode($ln, true);
            if (\is_array($decoded)) {
                $out[] = $decoded;
            }
        }

        return $out;
    }
}
