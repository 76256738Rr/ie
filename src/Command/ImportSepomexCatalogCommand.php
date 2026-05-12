<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use League\Csv\Reader;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Importa municipios únicos desde CPdescarga.xls guardado como CSV (UTF-8).
 * Columnas SEPOMEX típicas: c_estado, c_mnpio, d_estado, D_mnpio (o d_mnpio).
 *
 * d_estado → nombre de entidad (equivale a nom_ent en gis.escuela).
 * d_mnpio  → nombre de municipio (equivale a nom_mun en gis.escuela).
 */
class ImportSepomexCatalogCommand extends Command
{
    protected static $defaultName = 'import:sepomex-catalog';

    /** @var Connection */
    private $connection;

    /** @var string */
    private $projectDir;

    public function __construct(Connection $connection, KernelInterface $kernel)
    {
        parent::__construct();
        $this->connection = $connection;
        $this->projectDir = $kernel->getProjectDir();
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Carga gis.sepomex_municipio desde CSV exportado de CPdescarga.xls (SEPOMEX).')
            ->addArgument('csv', InputArgument::REQUIRED, 'Ruta al CSV (absoluta o relativa al proyecto)')
            ->addOption('delimiter', null, InputOption::VALUE_OPTIONAL, 'Separador (; o ,). Vacío = detectar por la primera línea.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $csvPath = $input->getArgument('csv');
        if (!preg_match('#^[A-Za-z]:[/\\\\]#', $csvPath) && '/' !== ($csvPath[0] ?? '')) {
            $csvPath = $this->projectDir.\DIRECTORY_SEPARATOR.$csvPath;
        }
        if (!is_readable($csvPath)) {
            $io->error('No se puede leer el archivo: '.$csvPath);

            return 1;
        }

        $delimiterOption = $input->getOption('delimiter');
        $delimiter = $delimiterOption ?: $this->guessDelimiter($csvPath);
        $io->note('Separador CSV: "'.$delimiter.'"');

        $this->ensureSchema();

        $reader = Reader::createFromPath($csvPath, 'r');
        $reader->setDelimiter($delimiter);
        $reader->setHeaderOffset(0);

        $headers = $reader->getHeader();
        $columnas = $this->columnasNormalizadasDesdeEncabezados($headers);

        foreach (['c_estado', 'c_mnpio', 'd_estado', 'd_mnpio'] as $required) {
            if (!isset($columnas[$required])) {
                $io->error(
                    'Falta la columna "'.$required.'" en el CSV. Encabezados reconocidos: '.
                    implode(', ', array_keys($columnas))
                );

                return 1;
            }
        }

        $records = $reader->getRecords();
        $dedupe = [];

        foreach ($records as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $norm = [];
            foreach ($row as $k => $v) {
                $norm[$this->normalizeKey((string) $k)] = $v;
            }

            $ce = $this->intish($this->cell($norm, 'c_estado'));
            $cm = $this->intish($this->cell($norm, 'c_mnpio'));
            $de = trim((string) $this->cell($norm, 'd_estado'));
            $dm = trim((string) $this->cell($norm, 'd_mnpio'));

            if (null === $ce || null === $cm || '' === $de || '' === $dm) {
                continue;
            }

            $dedupe[$ce.'|'.$cm] = [$ce, $cm, $de, $dm];
        }

        $rows = array_values($dedupe);
        $io->writeln(\sprintf('Municipios únicos (c_estado+c_mnpio): %d', \count($rows)));

        $this->connection->beginTransaction();
        try {
            $this->connection->exec('TRUNCATE gis.sepomex_municipio');
            $sql = 'INSERT INTO gis.sepomex_municipio (c_estado, c_mnpio, d_estado, d_mnpio) VALUES (?, ?, ?, ?)';
            $stmt = $this->connection->prepare($sql);
            $progress = new ProgressBar($output, \count($rows));
            $progress->start();
            foreach ($rows as $r) {
                $stmt->execute($r);
                $progress->advance();
            }
            $progress->finish();
            $output->writeln('');
            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();
            $io->error($e->getMessage());

            return 1;
        }

        $io->success(
            'Catálogo SEPOMEX cargado en gis.sepomex_municipio. El mapa listará estados (d_estado) y municipios (d_mnpio) desde este catálogo.'
        );

        return 0;
    }

    private function ensureSchema(): void
    {
        $this->connection->exec('CREATE SCHEMA IF NOT EXISTS gis');
        $this->connection->exec(
            'CREATE TABLE IF NOT EXISTS gis.sepomex_municipio (
                c_estado SMALLINT NOT NULL,
                c_mnpio SMALLINT NOT NULL,
                d_estado TEXT NOT NULL,
                d_mnpio TEXT NOT NULL,
                PRIMARY KEY (c_estado, c_mnpio)
            )'
        );
        $this->connection->exec(
            'CREATE INDEX IF NOT EXISTS idx_sepomex_municipio_d_estado ON gis.sepomex_municipio (d_estado)'
        );
    }

    private function guessDelimiter(string $path): string
    {
        $fh = fopen($path, 'rb');
        if (false === $fh) {
            return ',';
        }
        $line = fgets($fh);
        fclose($fh);
        if (false === $line || '' === $line) {
            return ',';
        }

        return substr_count($line, ';') > substr_count($line, ',') ? ';' : ',';
    }

    /**
     * @param string[] $headers
     *
     * @return array<string, true>
     */
    private function columnasNormalizadasDesdeEncabezados(array $headers): array
    {
        $map = [];
        foreach ($headers as $label) {
            $key = $this->normalizeKey((string) $label);
            if ('' === $key) {
                continue;
            }
            if ('d_mpio' === $key) {
                $key = 'd_mnpio';
            }
            $map[$key] = true;
        }

        return $map;
    }

    private function normalizeKey(string $h): string
    {
        $h = preg_replace('/^\xEF\xBB\xBF/', '', $h);

        return strtolower(trim($h));
    }

    /** @param array<string, mixed> $norm */
    private function cell(array $norm, string $key): ?string
    {
        if (!isset($norm[$key])) {
            return null;
        }
        $v = $norm[$key];

        return null === $v ? null : (string) $v;
    }

    private function intish(?string $v): ?int
    {
        if (null === $v || '' === trim($v)) {
            return null;
        }

        return (int) preg_replace('/[^\d\-]/', '', $v);
    }
}
