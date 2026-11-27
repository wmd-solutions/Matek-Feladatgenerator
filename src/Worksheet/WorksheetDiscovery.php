<?php

declare(strict_types=1);

/**
 * Fájl: src/Worksheet/WorksheetDiscovery.php
 * Funkció: Automatikus feladatlap-felderítő motor. Átvizsgálja a `worksheets/*.php` könyvtárat,
 *          betölti az összes `WorksheetInterface` modult, kategóriákba rendezi őket,
 *          és hibatűrően naplózza az esetleges hibás egyedi bővítményeket.
 *          Új feladattípus hozzáadásához elegendő egyetlen `.php` fájlt bemásolni a `worksheets/` mappába!
 */

namespace App\Worksheet;

use App\Logging\DebugLogger;
use Throwable;

final class WorksheetDiscovery
{
    /** @var array<string, WorksheetInterface>|null */
    private ?array $discovered = null;

    private readonly string $worksheetsDir;

    public function __construct(
        string $projectRoot,
        private readonly DebugLogger $logger,
    ) {
        $this->worksheetsDir = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . 'worksheets';
    }

    /**
     * Visszaadja az összes érvényes, felderített feladatlapot `id => WorksheetInterface` tömbként.
     *
     * @return array<string, WorksheetInterface>
     */
    public function all(): array
    {
        if ($this->discovered !== null) {
            return $this->discovered;
        }

        $items = [];
        if (!is_dir($this->worksheetsDir)) {
            $this->discovered = [];
            return [];
        }

        $files = glob($this->worksheetsDir . DIRECTORY_SEPARATOR . '*.php');
        if (!is_array($files)) {
            $this->discovered = [];
            return [];
        }

        sort($files, SORT_STRING);

        foreach ($files as $filePath) {
            $basename = basename($filePath, '.php');
            // Rejtett vagy segédfájlok (`_` előtaggal) kihagyása
            if ($basename === '' || str_starts_with($basename, '_')) {
                continue;
            }

            try {
                /** @var mixed $module */
                $module = require $filePath;

                if (!$module instanceof WorksheetInterface) {
                    $this->logger->warning('A feladatlap fájl nem WorksheetInterface példányt adott vissza, kihagyva.', [
                        'file' => basename($filePath),
                    ]);
                    continue;
                }

                if ($module instanceof AbstractWorksheet) {
                    $module->setFallbackId($basename);
                }

                $id = preg_replace('/[^a-z0-9_\-]/i', '', $module->id()) ?: $basename;
                $items[$id] = $module;
            } catch (Throwable $e) {
                $this->logger->error('Hiba egy drop-in feladatlap betöltése közben.', [
                    'file'  => basename($filePath),
                    'error' => $e->getMessage(),
                    'line'  => $e->getLine(),
                ]);
            }
        }

        // Rendezés: kategória sorrend -> feladaton belüli sorrend -> cím
        uasort($items, static function (WorksheetInterface $a, WorksheetInterface $b): int {
            $catCmp = $a->categoryOrder() <=> $b->categoryOrder();
            if ($catCmp !== 0) {
                return $catCmp;
            }
            $ordCmp = $a->order() <=> $b->order();
            if ($ordCmp !== 0) {
                return $ordCmp;
            }
            return strcmp($a->title(), $b->title());
        });

        $this->discovered = $items;
        return $this->discovered;
    }

    public function get(string $id): ?WorksheetInterface
    {
        $all = $this->all();
        return $all[$id] ?? null;
    }

    /**
     * Kategóriák szerint csoportosítva adja vissza a feladatlapokat a Dashboard számára.
     *
     * @return array<string, list<WorksheetInterface>>
     */
    public function groupedByCategory(): array
    {
        $groups = [];
        foreach ($this->all() as $worksheet) {
            $cat = $worksheet->category();
            if (!isset($groups[$cat])) {
                $groups[$cat] = [];
            }
            $groups[$cat][] = $worksheet;
        }
        return $groups;
    }

    /**
     * Publikus JSON metaadat-lista a REST API (`/api/worksheets`) és a kliensoldali kereső számára.
     *
     * @return list<array<string, mixed>>
     */
    public function toPublicMetadata(): array
    {
        $result = [];
        foreach ($this->all() as $id => $ws) {
            $result[] = [
                'id'                  => $id,
                'title'               => $ws->title(),
                'category'            => $ws->category(),
                'badge'               => $ws->badge(),
                'icon'                => $ws->icon(),
                'description'         => $ws->description(),
                'supports_hard'       => $ws->supportsHard(),
                'hard_label'          => $ws->hardLabel(),
                'supports_super_easy' => $ws->supportsSuperEasy(),
                'uses_number_range'   => $ws->usesNumberRange(),
                'shows_check_buttons' => $ws->showsCheckButtons(),
                'is_async_ai'         => $ws->isAsyncAi(),
                'print_orientation'   => $ws->printOrientation(),
            ];
        }
        return $result;
    }
}