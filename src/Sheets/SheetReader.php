<?php

namespace HighSolutions\TranslationManager\Sheets;

use HighSolutions\TranslationManager\Find\KeyCode;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;
use ZipArchive;

/**
 * Reads an uploaded spreadsheet into plain arrays: the texts of its working
 * sheet and, when the file still has it, the texts as they were downloaded.
 *
 * The file comes from outside, and may have been through Excel, Google
 * Sheets or someone's own script. Nothing in it is trusted: the reader only
 * says what the file holds, and SheetPlan decides what may be saved. Cells
 * are matched by the file and key written on their row, so rows can be
 * sorted or deleted. Formulas are never worked out.
 */
class SheetReader
{

    /**
     * What an .xlsx file holds.
     *
     * - columns: the language columns of the working sheet, by the first word of their header.
     * - cells: file => key => language => text, for the cells that have a text.
     * - formulas, twice: [file, key, language] of cells that hold a formula, and of
     *   cells whose row is in the file twice with different texts.
     * - exported: file => key => language => text or null, from the hidden
     *   sheet; null when the file has no hidden sheet.
     *
     * @return array{columns: string[], cells: array, formulas: array, twice: array, exported: array|null}
     *
     * @throws SheetRejected
     */
    public function read(string $path): array
    {
        $this->guard($path);

        try {
            $reader = new Xlsx();
            // Texts only: styles are not needed, and nothing outside the two sheets is loaded.
            $reader->setReadDataOnly(true);

            $names = $reader->listWorksheetNames($path);
            $work = in_array(SheetExporter::SHEET, $names, true) ? SheetExporter::SHEET : (array_values(array_diff($names, [SheetExporter::DATA_SHEET]))[0] ?? null);
            $wanted = array_values(array_filter([$work, in_array(SheetExporter::DATA_SHEET, $names, true) ? SheetExporter::DATA_SHEET : null], 'is_string'));

            $max = (int) config('translation-tool.sheet.max_rows', 20000);
            foreach ($reader->listWorksheetInfo($path) as $info) {
                // One more than the rows: the header.
                if (in_array($info['worksheetName'], $wanted, true) && $info['totalRows'] > $max + 1) {
                    throw new SheetRejected('The spreadsheet has too many rows.', 'sheet.errors.rows', ['max' => (string) $max]);
                }
            }

            $book = $work === null ? null : $reader->setLoadSheetsOnly($wanted)->load($path);

            // In here too: a cell that can't be read makes the file one that can't be read.
            $sheet = $book?->getSheetByName((string) $work);
            $rows = $sheet === null ? null : $this->rows($sheet);
            $data = $book?->getSheetByName(SheetExporter::DATA_SHEET);
            $exported = $data === null ? null : $this->rows($data);
        } catch (SheetRejected $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new SheetRejected('The spreadsheet could not be read: ' . $e->getMessage(), 'sheet.errors.unreadable');
        }

        if ($rows === null) {
            throw new SheetRejected('The spreadsheet has no File and Key columns.', 'sheet.errors.headers');
        }

        $result = ['columns' => $rows['columns'], 'cells' => [], 'formulas' => [], 'twice' => [], 'exported' => null];

        foreach ($rows['lines'] as [$file, $key, $cells]) {
            foreach ($cells as $locale => [$text, $formula]) {
                if ($formula) {
                    $result['formulas'][] = [$file, $key, $locale];
                } elseif ($text !== null && isset($result['cells'][$file][$key][$locale]) && $result['cells'][$file][$key][$locale] !== $text) {
                    $result['twice'][] = [$file, $key, $locale];
                } elseif ($text !== null) {
                    $result['cells'][$file][$key][$locale] = $text;
                }
            }
        }

        if ($exported !== null) {
            $result['exported'] = [];
            foreach ($exported['lines'] as [$file, $key, $cells]) {
                foreach ($exported['columns'] as $locale) {
                    $result['exported'][$file][$key][$locale] ??= $cells[$locale][0] ?? null;
                }
            }
        }

        $book->disconnectWorksheets();

        return $result;
    }

    /**
     * A text as the tool compares and saves it: without the key codes of find mode, and with one kind of line break.
     */
    public static function clean(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", KeyCode::strip($text));
    }

    /**
     * Refuse a file that is not a zip, or that unpacks to more than the limit, before anything reads it.
     */
    protected function guard(string $path): void
    {
        $zip = new ZipArchive();
        if (!is_file($path) || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new SheetRejected('The file is not an .xlsx spreadsheet.', 'sheet.errors.unreadable');
        }

        $bytes = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $bytes += (int) ($zip->statIndex($index)['size'] ?? 0);
        }
        $zip->close();

        if ($bytes > (int) config('translation-tool.sheet.max_unzipped_kb', 30720) * 1024) {
            throw new SheetRejected('The spreadsheet is too large.', 'sheet.errors.large');
        }
    }

    /**
     * A sheet's rows by its header row, or null when it has no File and Key columns.
     *
     * @return array{columns: string[], lines: array<int, array{0: string, 1: string, 2: array<string, array{0: string|null, 1: bool}>}>}|null
     */
    protected function rows(Worksheet $sheet): ?array
    {
        // Only cells that exist are visited, and their raw values: a formula is never run.
        $grid = [];
        foreach ($sheet->getCoordinates(false) as $coordinate) {
            [$column, $line] = Coordinate::indexesFromString($coordinate);
            $cell = $sheet->getCell($coordinate);
            $grid[$line][$column] = [$this->text($cell), $cell->getDataType() === DataType::TYPE_FORMULA];
        }
        ksort($grid);

        $file = $key = null;
        $columns = [];
        foreach ($grid[1] ?? [] as $column => [$header]) {
            $header = trim((string) $header);

            if (strcasecmp($header, SheetExporter::FILE) === 0) {
                $file ??= $column;
            } elseif (strcasecmp($header, SheetExporter::KEY) === 0) {
                $key ??= $column;
            } elseif (preg_match('/^[A-Za-z0-9_-]+/', $header, $match) && !in_array($match[0], $columns, true)) {
                // "fi (source)": the code is the first word.
                $columns[$column] = $match[0];
            }
        }

        if ($file === null || $key === null) {
            return null;
        }

        $lines = [];
        foreach ($grid as $line => $cells) {
            // A formula in the file or key cell names nothing.
            if ($line === 1 || ($cells[$file][0] ?? null) === null || ($cells[$key][0] ?? null) === null || $cells[$file][1] || $cells[$key][1]) {
                continue;
            }

            $texts = [];
            foreach ($columns as $column => $locale) {
                $texts[$locale] = $cells[$column] ?? [null, false];
            }
            $lines[] = [trim($cells[$file][0]), $cells[$key][0], $texts];
        }

        return ['columns' => array_values($columns), 'lines' => $lines];
    }

    /**
     * A cell's content as a text, or null for an empty cell.
     */
    protected function text(Cell $cell): ?string
    {
        $value = $cell->getValue();

        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        } elseif (is_bool($value)) {
            $value = $value ? 'TRUE' : 'FALSE';
        }

        if ($value === null || !is_scalar($value)) {
            return null;
        }

        $text = self::clean((string) $value);

        return trim($text) === '' ? null : $text;
    }

}
