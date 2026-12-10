<?php

namespace App\Services\MasterData;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\Position;
use App\Models\User;
use App\Models\WorkArea;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Models\Role;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvImportExportService
{
    /**
     * Stream a UTF-8 BOM CSV file download.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, scalar|null>>  $rows
     */
    public function streamCsvDownload(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM so Microsoft Excel renders UTF-8 characters properly
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);

            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Stream a native Office Open XML (.xlsx) file download (no Excel format-mismatch warning).
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, scalar|null>>  $rows
     */
    public function streamXlsxDownload(string $filename, array $headers, iterable $rows, string $sheetName = 'Data'): StreamedResponse
    {
        return $this->streamMultiSheetXlsxDownload($filename, [
            [
                'name' => $sheetName,
                'headers' => $headers,
                'rows' => $rows,
            ],
        ]);
    }

    /**
     * Stream a multi-sheet native Office Open XML (.xlsx) file download with optional DataValidation dropdowns.
     *
     * @param  array<int, array{name: string, headers: array<int, string>, rows: iterable<int, array<int, scalar|null>>, validations?: array<int, array{sqref: string, formula: string}>}>  $sheets
     */
    public function streamMultiSheetXlsxDownload(string $filename, array $sheets): StreamedResponse
    {
        return response()->streamDownload(function () use ($sheets): void {
            $tmpFile = tempnam(sys_get_temp_dir(), 'motiva_xlsx_');
            if ($tmpFile === false) {
                return;
            }

            $zip = new \ZipArchive();
            if ($zip->open($tmpFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                @unlink($tmpFile);

                return;
            }

            $escape = fn ($value): string => htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $colLetter = static function (int $index): string {
                $letter = '';
                $n = $index + 1;
                while ($n > 0) {
                    $rem = ($n - 1) % 26;
                    $letter = chr(65 + $rem) . $letter;
                    $n = intdiv($n - 1, 26);
                }

                return $letter;
            };

            $sheetCount = count($sheets);
            $contentTypesOverrides = '';
            $workbookSheetsXml = '';
            $workbookRelsXml = '';

            foreach ($sheets as $idx => $sheet) {
                $sheetNum = $idx + 1;
                $sheetName = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '-', $sheet['name'] ?? "Sheet{$sheetNum}") ?: "Sheet{$sheetNum}", 0, 31);
                $headers = array_values($sheet['headers'] ?? []);
                $rows = [];
                foreach ($sheet['rows'] ?? [] as $r) {
                    $rows[] = array_values($r);
                }

                $colWidths = [];
                foreach ($headers as $cIdx => $h) {
                    $colWidths[$cIdx] = max(14, min(42, mb_strlen((string) $h) + 5));
                }
                foreach ($rows as $r) {
                    foreach ($r as $cIdx => $val) {
                        $colWidths[$cIdx] = max($colWidths[$cIdx] ?? 14, min(42, mb_strlen((string) $val) + 4));
                    }
                }

                $colsXml = '<cols>';
                foreach ($colWidths as $cIdx => $w) {
                    $cNum = $cIdx + 1;
                    $colsXml .= '<col min="' . $cNum . '" max="' . $cNum . '" width="' . $w . '" customWidth="1"/>';
                }
                $colsXml .= '</cols>';

                $sheetDataXml = '<sheetData>';
                $rowNum = 1;

                if (! empty($headers)) {
                    $sheetDataXml .= '<row r="' . $rowNum . '" ht="22" customHeight="1">';
                    foreach ($headers as $cIdx => $h) {
                        $ref = $colLetter($cIdx) . $rowNum;
                        $sheetDataXml .= '<c r="' . $ref . '" t="inlineStr" s="1"><is><t>' . $escape($h) . '</t></is></c>';
                    }
                    $sheetDataXml .= '</row>';
                    $rowNum++;
                }

                foreach ($rows as $r) {
                    $sheetDataXml .= '<row r="' . $rowNum . '">';
                    foreach ($r as $cIdx => $val) {
                        $ref = $colLetter($cIdx) . $rowNum;
                        $sheetDataXml .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . $escape($val) . '</t></is></c>';
                    }
                    $sheetDataXml .= '</row>';
                    $rowNum++;
                }
                $sheetDataXml .= '</sheetData>';

                $validationsXml = '';
                $validations = $sheet['validations'] ?? [];
                if (! empty($validations)) {
                    $validationsXml = '<dataValidations count="' . count($validations) . '">';
                    foreach ($validations as $v) {
                        $validationsXml .= '<dataValidation type="list" allowBlank="1" showInputMessage="1" showErrorMessage="1" sqref="' . $escape($v['sqref']) . '">'
                            . '<formula1>' . $escape($v['formula']) . '</formula1>'
                            . '</dataValidation>';
                    }
                    $validationsXml .= '</dataValidations>';
                }

                $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
                    . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
                    . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                    . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
                    . $colsXml
                    . $sheetDataXml
                    . $validationsXml
                    . '</worksheet>';

                $zip->addFromString("xl/worksheets/sheet{$sheetNum}.xml", $sheetXml);
                $contentTypesOverrides .= '<Override PartName="/xl/worksheets/sheet' . $sheetNum . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
                $workbookSheetsXml .= '<sheet name="' . $escape($sheetName) . '" sheetId="' . $sheetNum . '" r:id="rId' . $sheetNum . '"/>';
                $workbookRelsXml .= '<Relationship Id="rId' . $sheetNum . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $sheetNum . '.xml"/>';
            }

            $stylesRelId = $sheetCount + 1;
            $contentTypesOverrides .= '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
            $workbookRelsXml .= '<Relationship Id="rId' . $stylesRelId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

            $zip->addFromString(
                '[Content_Types].xml',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . $contentTypesOverrides
                . '</Types>'
            );

            $zip->addFromString(
                '_rels/.rels',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>'
            );

            $zip->addFromString(
                'xl/workbook.xml',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
                . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets>' . $workbookSheetsXml . '</sheets>'
                . '</workbook>'
            );

            $zip->addFromString(
                'xl/_rels/workbook.xml.rels',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . $workbookRelsXml
                . '</Relationships>'
            );

            $zip->addFromString(
                'xl/styles.xml',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
                . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<fonts count="2">'
                . '<font><sz val="11"/><name val="Calibri"/></font>'
                . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
                . '</fonts>'
                . '<fills count="3">'
                . '<fill><patternFill patternType="none"/></fill>'
                . '<fill><patternFill patternType="gray125"/></fill>'
                . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/></patternFill></fill>'
                . '</fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="2">'
                . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
                . '</cellXfs>'
                . '</styleSheet>'
            );

            $zip->close();
            readfile($tmpFile);
            @unlink($tmpFile);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Stream an Excel 2003 SpreadsheetML (.xls) file download.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, scalar|null>>  $rows
     */
    public function streamXlsDownload(string $filename, array $headers, iterable $rows, string $sheetName = 'Data'): StreamedResponse
    {
        return $this->streamMultiSheetXlsDownload($filename, [
            [
                'name' => $sheetName,
                'headers' => $headers,
                'rows' => $rows,
            ],
        ]);
    }

    /**
     * Stream a multi-sheet Excel 2003 SpreadsheetML (.xls) file download.
     *
     * @param  array<int, array{name: string, headers: array<int, string>, rows: iterable<int, array<int, scalar|null>>}>  $sheets
     */
    public function streamMultiSheetXlsDownload(string $filename, array $sheets): StreamedResponse
    {
        return response()->streamDownload(function () use ($sheets): void {
            $escape = fn ($value): string => htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');

            echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
            echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" '
                . 'xmlns:o="urn:schemas-microsoft-com:office:office" '
                . 'xmlns:x="urn:schemas-microsoft-com:office:excel" '
                . 'xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";
            echo '<Styles>'
                . '<Style ss:ID="Header"><Font ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#1E3A8A" ss:Pattern="Solid"/></Style>'
                . '</Styles>' . "\n";

            foreach ($sheets as $sheet) {
                $sheetName = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '-', $sheet['name'] ?? 'Data') ?: 'Data', 0, 31);
                $headers = $sheet['headers'] ?? [];
                $rows = $sheet['rows'] ?? [];

                echo '<Worksheet ss:Name="' . $escape($sheetName) . '"><Table>' . "\n";

                if (! empty($headers)) {
                    echo '<Row>';
                    foreach ($headers as $header) {
                        echo '<Cell ss:StyleID="Header"><Data ss:Type="String">' . $escape($header) . '</Data></Cell>';
                    }
                    echo "</Row>\n";
                }

                foreach ($rows as $row) {
                    echo '<Row>';
                    foreach ($row as $cell) {
                        echo '<Cell><Data ss:Type="String">' . $escape($cell) . '</Data></Cell>';
                    }
                    echo "</Row>\n";
                }

                echo '</Table>';

                foreach ($sheet['validations'] ?? [] as $validation) {
                    echo '<DataValidation xmlns="urn:schemas-microsoft-com:office:excel">'
                        . '<Range>' . $escape($validation['range']) . '</Range>'
                        . '<Type>List</Type>'
                        . '<CellRangeList/>'
                        . '<Value>' . $escape($validation['formula']) . '</Value>'
                        . '</DataValidation>';
                }

                echo '</Worksheet>' . "\n";
            }

            echo '</Workbook>';
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
        ]);
    }

    /**
     * Stream a dynamic multi-sheet Employee import template (.xls) populated from live master data.
     */
    public function streamEmployeeImportTemplateXls(?string $workAreaId = null): StreamedResponse
    {
        $org = Organization::first();
        $dept = Department::first();
        $staffPos = Position::where('code', 'STF')->first() ?? Position::orderByDesc('level')->first();

        $depts = Department::orderBy('code')->get()->map(fn (Department $d) => "{$d->code} — {$d->name}")->values()->all();
        $areas = WorkArea::query()
            ->when($workAreaId, fn ($q) => $q->whereKey($workAreaId))
            ->orderBy('name')
            ->get()
            ->map(fn (WorkArea $w) => "{$w->code} — {$w->name}")
            ->values()
            ->all();
        $positions = Position::orderBy('level')->orderBy('name')->get()->map(fn (Position $p) => "{$p->code} — {$p->name}")->values()->all();
        $orgs = Organization::orderBy('code')->get()->map(fn (Organization $o) => "{$o->code} — {$o->name}")->values()->all();
        $roles = Role::orderBy('name')->pluck('name')->values()->all();
        $managers = array_merge(
            ['-'],
            Employee::query()
                ->when($workAreaId, fn ($q) => $q->where('work_area_id', $workAreaId))
                ->orderBy('name')
                ->limit(100)
                ->get()
                ->map(fn (Employee $e) => "{$e->identity_number} — {$e->name}")
                ->values()
                ->all()
        );
        $modes = ['non_shift', 'shift'];

        $exampleRow = [
            'PKJ-' . now()->format('Y') . '001',
            'Contoh Nama Pegawai',
            'contoh.pegawai',
            'contoh.pegawai@pgn.co.id',
            $roles[0] ?? 'Staff',
            $orgs[0] ?? ($org?->code ?? 'PKJ'),
            $depts[0] ?? ($dept?->code ?? 'MESI'),
            $areas[0] ?? '',
            $positions[0] ?? ($staffPos?->code ?? 'STF'),
            '-',
            '0',
            '0',
            'non_shift',
        ];

        $maxRows = max(1, count($depts), count($areas), count($positions), count($orgs), count($roles), count($managers), count($modes));
        $refRows = [];
        for ($i = 0; $i < $maxRows; $i++) {
            $refRows[] = [
                $orgs[$i] ?? '',
                $depts[$i] ?? '',
                $areas[$i] ?? '',
                $positions[$i] ?? '',
                $roles[$i] ?? '',
                $managers[$i] ?? '',
                $modes[$i] ?? '',
            ];
        }

        $colLetter = static function (int $index): string {
            $letter = '';
            $n = $index + 1;
            while ($n > 0) {
                $rem = ($n - 1) % 26;
                $letter = chr(65 + $rem) . $letter;
                $n = intdiv($n - 1, 26);
            }

            return $letter;
        };

        $validations = [];
        $addListValidation = function (int $colIndex, string $refCol, array $items) use (&$validations, $colLetter): void {
            if (empty($items)) {
                return;
            }
            $endRow = count($items) + 1;
            $col = $colLetter($colIndex - 1);
            $validations[] = [
                'sqref' => "{$col}2:{$col}500",
                'formula' => "Referensi!\${$refCol}\$2:\${$refCol}\${$endRow}",
            ];
        };

        $addListValidation(5, 'E', $roles);
        $addListValidation(6, 'A', $orgs);
        $addListValidation(7, 'B', $depts);
        $addListValidation(8, 'C', $areas);
        $addListValidation(9, 'D', $positions);
        $addListValidation(10, 'F', $managers);
        $addListValidation(13, 'G', $modes);

        return $this->streamMultiSheetXlsxDownload('template-import-pegawai.xlsx', [
            [
                'name' => 'Template Import Pegawai',
                'headers' => ['nip', 'nama_pegawai', 'username', 'email', 'role', 'perusahaan', 'unit_kerja', 'area_kerja', 'jabatan', 'atasan_langsung', 'upah_dasar', 'tunjangan_posisi', 'pola_lembur'],
                'rows' => [$exampleRow],
                'validations' => $validations,
            ],
            [
                'name' => 'Referensi',
                'headers' => ['perusahaan', 'unit_kerja', 'area_kerja', 'jabatan', 'role', 'atasan_langsung', 'pola_lembur'],
                'rows' => $refRows,
            ],
        ]);
    }

    /**
     * Parse an uploaded spreadsheet (.xls SpreadsheetML/HTML, .xlsx, or .csv) from local disk.
     *
     * @return array<int, array<string, string>>
     */
    public function parseUploadedSpreadsheet(string $storedPath): array
    {
        $fullPath = Storage::disk('local')->path($storedPath);
        if (! is_file($fullPath)) {
            return [];
        }

        $content = file_get_contents($fullPath);
        if ($content === false || $content === '') {
            Storage::disk('local')->delete($storedPath);

            return [];
        }

        // 1. XLSX (ZIP signature PK\x03\x04) via native ZipArchive + SimpleXML
        if (str_starts_with($content, "PK\x03\x04") && class_exists(\ZipArchive::class)) {
            $rawRows = $this->parseXlsxRows($fullPath);
            Storage::disk('local')->delete($storedPath);

            return $this->mapRawRowsToAssociative($rawRows);
        }

        // 2. Excel 2003 SpreadsheetML XML (.xls)
        if (str_contains($content, 'schemas-microsoft-com:office:spreadsheet') || str_contains($content, '<Workbook')) {
            libxml_use_internal_errors(true);
            $xml = simplexml_load_string($content);
            libxml_clear_errors();

            if ($xml !== false) {
                $namespaces = $xml->getNamespaces(true);
                $ssNs = $namespaces['ss'] ?? 'urn:schemas-microsoft-com:office:spreadsheet';
                $xml->registerXPathNamespace('ss', $ssNs);

                $rawRows = [];
                $rowNodes = $xml->xpath('//ss:Worksheet[1]//ss:Table/ss:Row') ?: $xml->xpath('//Worksheet[1]//Table/Row') ?: [];
                foreach ($rowNodes as $rowNode) {
                    $cells = [];
                    $colIndex = 0;
                    $cellNodes = $rowNode->children($ssNs)->Cell ?? $rowNode->Cell ?? [];
                    foreach ($cellNodes as $cellNode) {
                        $attrs = $cellNode->attributes($ssNs);
                        if (isset($attrs['Index'])) {
                            $colIndex = max(0, ((int) $attrs['Index']) - 1);
                        }
                        while (count($cells) < $colIndex) {
                            $cells[] = '';
                        }
                        $dataNode = $cellNode->children($ssNs)->Data ?? $cellNode->Data ?? null;
                        $cells[$colIndex] = trim((string) ($dataNode ?? ''));
                        $colIndex++;
                    }
                    $rawRows[] = $cells;
                }

                Storage::disk('local')->delete($storedPath);

                return $this->mapRawRowsToAssociative($rawRows);
            }
        }

        // 3. Fallback: CSV
        return $this->parseUploadedCsv($storedPath);
    }

    /**
     * Parse the first worksheet of an .xlsx file into a 2D array using ZipArchive & SimpleXML.
     *
     * @return array<int, array<int, string>>
     */
    protected function parseXlsxRows(string $fullPath): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($fullPath) !== true) {
            return [];
        }

        $sharedStrings = [];
        $sharedXmlStr = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXmlStr !== false) {
            libxml_use_internal_errors(true);
            $sharedXml = simplexml_load_string($sharedXmlStr);
            libxml_clear_errors();
            if ($sharedXml !== false) {
                foreach ($sharedXml->si ?? [] as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $text = '';
                        foreach ($si->r ?? [] as $run) {
                            $text .= (string) ($run->t ?? '');
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }
        }

        $sheetXmlStr = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXmlStr === false) {
            return [];
        }

        libxml_use_internal_errors(true);
        $sheetXml = simplexml_load_string($sheetXmlStr);
        libxml_clear_errors();
        if ($sheetXml === false) {
            return [];
        }

        $colIndexFromRef = static function (string $ref): int {
            if (! preg_match('/^([A-Z]+)/i', $ref, $m)) {
                return -1;
            }
            $letters = strtoupper($m[1]);
            $index = 0;
            $len = strlen($letters);
            for ($i = 0; $i < $len; $i++) {
                $index = $index * 26 + (ord($letters[$i]) - 64);
            }

            return $index - 1;
        };

        $rawRows = [];
        foreach ($sheetXml->sheetData->row ?? [] as $rowNode) {
            $cells = [];
            $fallbackIdx = 0;
            foreach ($rowNode->c ?? [] as $cellNode) {
                $ref = (string) ($cellNode['r'] ?? '');
                $colIdx = $ref !== '' ? $colIndexFromRef($ref) : $fallbackIdx;
                if ($colIdx < 0) {
                    $colIdx = $fallbackIdx;
                }
                while (count($cells) < $colIdx) {
                    $cells[] = '';
                }

                $type = (string) ($cellNode['t'] ?? '');
                $val = '';
                if ($type === 's') {
                    $idx = (int) ($cellNode->v ?? 0);
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    if (isset($cellNode->is->t)) {
                        $val = (string) $cellNode->is->t;
                    } else {
                        foreach ($cellNode->is->r ?? [] as $run) {
                            $val .= (string) ($run->t ?? '');
                        }
                    }
                } else {
                    $val = (string) ($cellNode->v ?? '');
                }

                $cells[$colIdx] = trim($val);
                $fallbackIdx = $colIdx + 1;
            }
            $rawRows[] = $cells;
        }

        return $rawRows;
    }

    /**
     * @param  array<int, array<int, string>>  $rawRows
     * @return array<int, array<string, string>>
     */
    protected function mapRawRowsToAssociative(array $rawRows): array
    {
        if (count($rawRows) < 2) {
            return [];
        }

        $headers = array_map(function ($header): string {
            $clean = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header) ?? '';

            return strtolower(trim(str_replace(' ', '_', $clean)));
        }, $rawRows[0]);

        $rows = [];
        foreach (array_slice($rawRows, 1) as $data) {
            if (count(array_filter($data, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $row = [];
            foreach ($headers as $index => $key) {
                if ($key === '') {
                    continue;
                }
                $row[$key] = trim((string) ($data[$index] ?? ''));
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Parse an uploaded CSV file from the local disk into associative rows and delete the temp file.
     *
     * @return array<int, array<string, string>>
     */
    public function parseUploadedCsv(string $storedPath): array
    {
        $fullPath = Storage::disk('local')->path($storedPath);
        if (! is_file($fullPath)) {
            return [];
        }

        $handle = fopen($fullPath, 'r');
        if ($handle === false) {
            return [];
        }

        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);
            Storage::disk('local')->delete($storedPath);

            return [];
        }

        $delimiter = str_contains($firstLine, ';') && ! str_contains($firstLine, ',') ? ';' : ',';
        rewind($handle);

        $headers = fgetcsv($handle, 0, $delimiter);
        if (! is_array($headers)) {
            fclose($handle);
            Storage::disk('local')->delete($storedPath);

            return [];
        }

        $normalizedHeaders = array_map(function ($header): string {
            $clean = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header) ?? '';

            return strtolower(trim(str_replace(' ', '_', $clean)));
        }, $headers);

        $rows = [];
        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($data === [null] || count(array_filter($data, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $row = [];
            foreach ($normalizedHeaders as $index => $key) {
                if ($key === '') {
                    continue;
                }
                $row[$key] = trim((string) ($data[$index] ?? ''));
            }
            $rows[] = $row;
        }

        fclose($handle);
        Storage::disk('local')->delete($storedPath);

        return $rows;
    }

    /**
     * Import departments from CSV rows.
     *
     * @return array{created: int, updated: int, skipped: int}
     */
    public function importDepartments(string $storedPath): array
    {
        $rows = $this->parseUploadedSpreadsheet($storedPath);
        $defaultOrg = Organization::first() ?? Organization::create([
            'name' => 'PT Permata Karya Jasa',
            'code' => 'PKJ',
        ]);

        $stats = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        foreach ($rows as $row) {
            $code = $row['kode'] ?? $row['code'] ?? '';
            $name = $row['nama_unit_kerja'] ?? $row['name'] ?? '';
            $orgName = $row['organisasi'] ?? '';

            if ($code === '' && $name === '') {
                $stats['skipped']++;
                continue;
            }

            $org = $orgName !== ''
                ? (Organization::where('name', $orgName)->orWhere('code', $orgName)->first() ?? $defaultOrg)
                : $defaultOrg;

            $existing = $code !== ''
                ? Department::where('code', $code)->first()
                : Department::where('name', $name)->first();

            if ($existing) {
                $existing->update([
                    'organization_id' => $org->id,
                    'name' => $name !== '' ? $name : $existing->name,
                    'code' => $code !== '' ? $code : $existing->code,
                ]);
                $stats['updated']++;
            } else {
                Department::create([
                    'organization_id' => $org->id,
                    'name' => $name !== '' ? $name : $code,
                    'code' => $code !== '' ? $code : strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name) ?? 'DEP', 0, 10)),
                ]);
                $stats['created']++;
            }
        }

        return $stats;
    }

    /**
     * Import positions from CSV rows.
     *
     * @return array{created: int, updated: int, skipped: int}
     */
    public function importPositions(string $storedPath): array
    {
        $rows = $this->parseUploadedSpreadsheet($storedPath);
        $stats = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        foreach ($rows as $row) {
            $code = $row['kode'] ?? $row['code'] ?? '';
            $name = $row['nama_jabatan'] ?? $row['name'] ?? '';
            $level = is_numeric($row['level'] ?? null) ? (int) $row['level'] : 4;

            if ($code === '' && $name === '') {
                $stats['skipped']++;
                continue;
            }

            $existing = $code !== ''
                ? Position::where('code', $code)->first()
                : Position::where('name', $name)->first();

            if ($existing) {
                $existing->update([
                    'name' => $name !== '' ? $name : $existing->name,
                    'code' => $code !== '' ? $code : $existing->code,
                    'level' => $level,
                ]);
                $stats['updated']++;
            } else {
                Position::create([
                    'name' => $name !== '' ? $name : $code,
                    'code' => $code !== '' ? $code : strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name) ?? 'POS', 0, 10)),
                    'level' => $level,
                ]);
                $stats['created']++;
            }
        }

        return $stats;
    }

    /**
     * Import employees from spreadsheet rows.
     *
     * @return array{created: int, updated: int, skipped: int}
     */
    public function importEmployees(string $storedPath, ?string $restrictedWorkAreaId = null): array
    {
        $rows = $this->parseUploadedSpreadsheet($storedPath);
        $defaultOrg = Organization::first();
        $defaultDept = Department::first();
        $defaultPos = Position::first();

        $stats = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        foreach ($rows as $row) {
            $nip = trim((string) ($row['nip'] ?? $row['identity_number'] ?? ''));
            $name = trim((string) ($row['nama_pegawai'] ?? $row['name'] ?? ''));

            if ($nip === '' || $name === '') {
                $stats['skipped']++;
                continue;
            }

            $extractCode = static function (string $value): string {
                $trimmed = trim($value);
                if (str_contains($trimmed, ' — ')) {
                    return trim(explode(' — ', $trimmed, 2)[0]);
                }

                return $trimmed;
            };

            $orgRef = $extractCode((string) ($row['perusahaan'] ?? $row['organisasi'] ?? ''));
            $organization = $orgRef !== ''
                ? (Organization::whereRaw('LOWER(code) = ?', [strtolower($orgRef)])
                    ->orWhereRaw('LOWER(name) = ?', [strtolower($orgRef)])
                    ->first() ?? $defaultOrg)
                : $defaultOrg;

            $deptCode = $extractCode((string) ($row['kode_unit_kerja'] ?? ''));
            $deptName = $extractCode((string) ($row['unit_kerja'] ?? ''));
            $deptRef = $deptCode !== '' ? $deptCode : $deptName;
            $department = $deptRef !== ''
                ? (Department::whereRaw('LOWER(code) = ?', [strtolower($deptRef)])
                    ->orWhereRaw('LOWER(name) = ?', [strtolower($deptRef)])
                    ->first() ?? $defaultDept)
                : $defaultDept;

            $areaRef = $extractCode((string) ($row['area_kerja'] ?? $row['work_area'] ?? ''));
            $workArea = $restrictedWorkAreaId
                ? WorkArea::find($restrictedWorkAreaId)
                : ($areaRef !== ''
                    ? WorkArea::whereRaw('LOWER(code) = ?', [strtolower($areaRef)])
                        ->orWhereRaw('LOWER(name) = ?', [strtolower($areaRef)])
                        ->first()
                    : null);

            $posCode = $extractCode((string) ($row['kode_jabatan'] ?? ''));
            $posName = $extractCode((string) ($row['jabatan'] ?? ''));
            $posRef = $posCode !== '' ? $posCode : $posName;
            $position = $posRef !== ''
                ? (Position::whereRaw('LOWER(code) = ?', [strtolower($posRef)])
                    ->orWhereRaw('LOWER(name) = ?', [strtolower($posRef)])
                    ->first() ?? $defaultPos)
                : $defaultPos;

            if (! $department || ! $position) {
                $stats['skipped']++;
                continue;
            }

            $existing = Employee::where('identity_number', $nip)->first();
            if ($restrictedWorkAreaId && $existing && $existing->work_area_id && (string) $existing->work_area_id !== $restrictedWorkAreaId) {
                $stats['skipped']++;
                continue;
            }

            $managerRef = $extractCode((string) ($row['atasan_langsung'] ?? ''));
            $managerId = null;
            if ($managerRef !== '' && $managerRef !== '-') {
                $managerId = Employee::query()
                    ->when($restrictedWorkAreaId, fn ($q) => $q->where('work_area_id', $restrictedWorkAreaId))
                    ->where(function ($q) use ($managerRef) {
                        $q->where('identity_number', $managerRef)
                            ->orWhereRaw('LOWER(name) = ?', [strtolower($managerRef)])
                            ->orWhereHas('user', fn ($uq) => $uq->whereRaw('LOWER(username) = ?', [strtolower($managerRef)]));
                    })
                    ->value('id');
            }

            $email = trim((string) ($row['email'] ?? ''));
            $username = trim((string) ($row['username'] ?? ''));
            $roleRaw = trim((string) ($row['role'] ?? $row['peran'] ?? ''));
            $user = $existing?->user;

            if ($email !== '' || $username !== '') {
                $matchedUser = User::query()
                    ->when($username !== '', fn ($q) => $q->whereRaw('LOWER(username) = ?', [strtolower($username)]))
                    ->when($username === '' && $email !== '', fn ($q) => $q->whereRaw('LOWER(email) = ?', [strtolower($email)]))
                    ->first();

                if (! $matchedUser && $email !== '') {
                    $matchedUser = User::whereRaw('LOWER(email) = ?', [strtolower($email)])->first();
                }

                if ($matchedUser) {
                    $user = $matchedUser;
                    $userUpdates = ['name' => $name];
                    if ($username !== '' && $user->username !== $username && ! User::where('username', $username)->where('id', '!=', $user->id)->exists()) {
                        $userUpdates['username'] = $username;
                    }
                    if ($email !== '' && $user->email !== $email && ! User::where('email', $email)->where('id', '!=', $user->id)->exists()) {
                        $userUpdates['email'] = $email;
                    }
                    $user->update($userUpdates);
                } else {
                    $resolvedUsername = $username !== '' ? $username : Str::slug(explode('@', $email)[0] ?: $nip, '.');
                    if (User::where('username', $resolvedUsername)->exists()) {
                        $resolvedUsername .= '.' . Str::lower(Str::random(4));
                    }
                    $emailLocal = Str::slug($resolvedUsername, '.') ?: 'user';
                    $resolvedEmail = $email !== '' ? $email : "{$emailLocal}@motiva.local";
                    if (User::where('email', $resolvedEmail)->exists()) {
                        $resolvedEmail = "{$emailLocal}." . Str::lower(Str::random(4)) . '@motiva.local';
                    }

                    $user = User::create([
                        'name' => $name,
                        'username' => $resolvedUsername,
                        'email' => $resolvedEmail,
                        'password' => Hash::make(Str::random(24)),
                    ]);

                    if ($roleRaw === '' && Role::where('name', 'Staff')->exists()) {
                        $user->assignRole('Staff');
                    }
                }

                if ($user && $roleRaw !== '') {
                    $requestedRoles = array_values(array_filter(array_map('trim', explode(',', $roleRaw))));
                    $validRoles = Role::whereIn('name', $requestedRoles)->pluck('name')->all();
                    if (! empty($validRoles)) {
                        $user->syncRoles($validRoles);
                    }
                }
            }

            $baseSalary = isset($row['upah_dasar']) && $row['upah_dasar'] !== ''
                ? (float) preg_replace('/[^0-9.]/', '', (string) $row['upah_dasar'])
                : ($existing?->base_salary ?? 0);
            $posAllowance = isset($row['tunjangan_posisi']) && $row['tunjangan_posisi'] !== ''
                ? (float) preg_replace('/[^0-9.]/', '', (string) $row['tunjangan_posisi'])
                : ($existing?->position_allowance ?? 0);
            $overtimeModeRaw = strtolower(trim((string) ($row['pola_lembur'] ?? '')));
            $overtimeMode = in_array($overtimeModeRaw, ['shift', 'non_shift'], true)
                ? $overtimeModeRaw
                : ($existing?->overtime_work_mode ?? 'non_shift');

            $payload = [
                'organization_id' => $organization?->id ?? $department->organization_id ?? $defaultOrg?->id,
                'department_id' => $department->id,
                'work_area_id' => $restrictedWorkAreaId ?? $workArea?->id ?? $existing?->work_area_id,
                'position_id' => $position->id,
                'manager_id' => $managerId ?? $existing?->manager_id,
                'user_id' => $user?->id ?? $existing?->user_id,
                'name' => $name,
                'identity_number' => $nip,
                'base_salary' => $baseSalary,
                'position_allowance' => $posAllowance,
                'overtime_work_mode' => $overtimeMode,
            ];

            if ($existing) {
                $existing->update($payload);
                $stats['updated']++;
            } else {
                Employee::create($payload);
                $stats['created']++;
            }
        }

        return $stats;
    }
}

