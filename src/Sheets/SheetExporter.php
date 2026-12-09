<?php

namespace HighSolutions\TranslationManager\Sheets;

use HighSolutions\TranslationManager\Access;
use HighSolutions\TranslationManager\Files\LangFiles;
use HighSolutions\TranslationManager\Service;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Builds the spreadsheet a person downloads: one row per key, one column
 * per language shown. The file opens in Excel and in Google Sheets.
 *
 * A second, hidden sheet repeats the texts as they were at the download. An
 * upload compares the two to tell which cells the person changed, also in the
 * columns that are only for reading: a source text that changed in the tool
 * since the download is then not taken for the person's change. The hidden
 * sheet only helps with that: what a person may see or edit is always decided
 * from their own access.
 *
 * The header cells are the same in every language of the tool, so a file can
 * be read back whatever language the page is in.
 */
class SheetExporter
{

    /** The sheet people work in. */
    const SHEET = 'Translations';

    /** The hidden sheet with the texts as they were downloaded. */
    const DATA_SHEET = 'tool-data';

    const FILE = 'File';

    const KEY = 'Key';

    const SOURCE = 'source';

    const REFERENCE = 'reference';

    /** Excel keeps at most this many characters in a cell. */
    const CELL_MAX = 32767;

    const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(protected Access $access, protected LangFiles $files)
    {
    }

    /**
     * The workbook for these rows.
     *
     * @param  array<string, array<string, array<string, string|null>>>  $rows  file => key => locale => text, as Finder::texts() returns them
     * @param  string[]  $locales  The languages to put in columns, in order.
     */
    public function build(array $rows, array $locales): Spreadsheet
    {
        $locales = array_values($locales);
        $editable = $this->editable($locales);

        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle(self::SHEET);
        $data = $book->createSheet()->setTitle(self::DATA_SHEET);

        $this->headers($sheet, array_map(fn ($locale) => $this->header($locale), $locales));
        $this->headers($data, $locales);

        $line = 1;
        foreach ($rows as $file => $keys) {
            foreach ($keys as $key => $cells) {
                $line++;
                $texts = [];
                foreach ($locales as $locale) {
                    $texts[$locale] = $this->text($cells[$locale] ?? null);
                }

                $this->line($sheet, $line, (string) $file, (string) $key, array_values($texts));
                $this->line($data, $line, (string) $file, (string) $key, array_values($texts));
            }
        }

        $this->layout($sheet, $locales, $editable, $line);

        // Hidden and locked: nobody needs to touch it, and an upload works without it too.
        $data->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        $data->getProtection()->setSheet(true);

        $book->setActiveSheetIndex(0);

        return $book;
    }

    /**
     * The columns an upload may change: never the source language, and for a translator only the granted languages.
     *
     * @param  string[]  $locales
     * @return string[]
     */
    public function editable(array $locales): array
    {
        $source = $this->files->sourceLocale();
        $granted = $this->access->isAdmin() ? $locales : ($this->access->grant()?->locales ?? []);

        return array_values(array_filter($locales, fn ($locale) => $locale !== $source && in_array($locale, $granted, true)));
    }

    /**
     * A language's header cell: its code first, so an upload can read it, then what the column is for.
     */
    public function header(string $locale): string
    {
        if ($locale === $this->files->sourceLocale()) {
            return $locale . ' (' . self::SOURCE . ')';
        }

        return $locale === $this->access->grant()?->reference_locale ? $locale . ' (' . self::REFERENCE . ')' : $locale;
    }

    /**
     * The download's name: what it holds and the day. A lang file's
     * download is named after the file; one across files is "search" when
     * filters narrowed it and "all" when it holds every text. Nothing about
     * the person, and never the search words.
     */
    public function fileName(?string $file = null, bool $filtered = false): string
    {
        // Letters of any alphabet stay; a slash or a space can't be in a file name everywhere.
        $what = trim((string) preg_replace('/[^\pL\pN._-]+/u', '-', (string) $file), '-.');
        if ($what === '') {
            $what = $filtered ? 'search' : 'all';
        }

        return 'translations_' . $what . '_' . date('Y-m-d') . '.xlsx';
    }

    /**
     * Send the workbook to a file or to the browser.
     */
    public function write(Spreadsheet $book, string $to = 'php://output'): void
    {
        (new Xlsx($book))->save($to);
        $book->disconnectWorksheets();
    }

    /**
     * A text for a cell. A text too long for a cell is left out, so a cut text never comes back as a change.
     */
    protected function text(?string $value): ?string
    {
        return $value === null || mb_strlen($value) > self::CELL_MAX ? null : $value;
    }

    /**
     * @param  string[]  $columns  The header of each language column.
     */
    protected function headers(Worksheet $sheet, array $columns): void
    {
        $this->line($sheet, 1, self::FILE, self::KEY, $columns);
    }

    /**
     * One row of cells. Every value is stored as a string, so a text that starts with "=" never becomes a formula.
     *
     * @param  array<int, string|null>  $texts
     */
    protected function line(Worksheet $sheet, int $line, string $file, string $key, array $texts): void
    {
        foreach ([$file, $key, ...$texts] as $index => $text) {
            if ($text !== null) {
                $sheet->setCellValueExplicit([$index + 1, $line], $text, DataType::TYPE_STRING);
            }
        }
    }

    /**
     * How the working sheet looks and what can be typed where.
     *
     * @param  string[]  $locales
     * @param  string[]  $editable
     */
    protected function layout(Worksheet $sheet, array $locales, array $editable, int $last): void
    {
        $end = Coordinate::stringFromColumnIndex(count($locales) + 2);
        $all = $sheet->getStyle("A1:{$end}{$last}");

        // Text format: Excel then keeps "1/2", "007" and "=a" as typed.
        $all->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $all->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getStyle("A1:{$end}1")->getFont()->setBold(true);

        $sheet->getColumnDimension('A')->setWidth(22);
        $sheet->getColumnDimension('B')->setWidth(32);
        $this->readOnly($sheet, "A1:B{$last}");

        foreach ($locales as $index => $locale) {
            $column = Coordinate::stringFromColumnIndex($index + 3);
            $sheet->getColumnDimension($column)->setWidth(50);

            if (Service::isRtl($locale)) {
                $sheet->getStyle("{$column}2:{$column}{$last}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setReadOrder(Alignment::READORDER_RTL);
            }

            if (in_array($locale, $editable, true) && $last > 1) {
                $sheet->getStyle("{$column}2:{$column}{$last}")->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
                $this->readOnly($sheet, "{$column}1");
            } else {
                $this->readOnly($sheet, "{$column}1:{$column}{$last}");
            }
        }

        // The header row and the file and key columns stay in view.
        $sheet->freezePane('C2');

        // Only the unlocked cells take typing; column widths and row heights stay free.
        $sheet->getProtection()->setSheet(true)->setFormatColumns(false)->setFormatRows(false);
    }

    /**
     * Grey marks the cells that are only for reading.
     */
    protected function readOnly(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EEEEEE');
    }

}
