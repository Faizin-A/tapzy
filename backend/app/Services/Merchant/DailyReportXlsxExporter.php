<?php

namespace App\Services\Merchant;

use ZipArchive;

class DailyReportXlsxExporter
{
    public function content(array $report): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'tapzy-xlsx-');
        if ($tempPath === false) {
            throw new \RuntimeException('Unable to create temporary XLSX file.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tempPath, ZipArchive::OVERWRITE) !== true) {
            @unlink($tempPath);
            throw new \RuntimeException('Unable to open XLSX archive.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', $this->rootRels());
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->addFromString('xl/styles.xml', $this->styles());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->summarySheet($report));
        $zip->addFromString('xl/worksheets/sheet2.xml', $this->detailSheet($report));
        $zip->close();

        $content = file_get_contents($tempPath);
        @unlink($tempPath);

        if ($content === false) {
            throw new \RuntimeException('Unable to read generated XLSX file.');
        }

        return $content;
    }

    private function summarySheet(array $report): string
    {
        $rows = [];
        $rows[] = $this->titleRow('LAPORAN REKAP HARIAN TAPZY', 4);
        $rows[] = $this->labelValueRow('Nama Toko', (string) ($report['store_name'] ?? ''));
        $rows[] = $this->labelValueRow('Periode', $this->periodLabel($report));
        $rows[] = $this->labelValueRow('Tanggal Export', date('d/m/Y'));
        $rows[] = $this->labelValueRow('Waktu Export', date('H:i:s'));
        $rows[] = $this->emptyRow(2);
        $rows[] = $this->headerRow(['Statistik', 'Nilai'], 2);

        $statistics = [
            ['Total antrean', (int) $report['total_queues'], 'number'],
            ['Antrean selesai', (int) $report['completed_queues'], 'number'],
            ['Antrean dibatalkan', (int) $report['cancelled_queues'], 'number'],
            ['Antrean dilewati', (int) $report['skipped_queues'], 'number'],
            ['Antrean aktif/menunggu', (int) $report['active_queues'], 'number'],
            ['Total transaksi', (int) $report['completed_orders'], 'number'],
            ['Total pendapatan', (float) $report['revenue'], 'money'],
        ];

        foreach ($statistics as [$label, $value, $type]) {
            $rows[] = $this->labelValueRow((string) $label, $value, $type === 'money' ? 'money' : 'number');
        }

        return $this->sheetXml($rows, [28, 24], 'A7', null, 60);
    }

    private function detailSheet(array $report): string
    {
        $header = ['No', 'Tanggal', 'Waktu', 'Nomor Antrean', 'Nama Pelanggan', 'Nomor WhatsApp', 'Item Pesanan', 'Jumlah Item', 'Total Transaksi', 'Status Antrean'];
        $rows = [$this->headerRow($header)];

        $number = 1;
        foreach ($report['details'] as $detail) {
            $itemSummary = implode('; ', array_map(
                static fn (array $item): string => $item['product_name'].' x'.$item['quantity'],
                $detail['items'] ?? []
            ));

            $rows[] = [
                ['number', $number++, 'number', 'center'],
                ['date', $detail['session_date'] ?? $report['period_start'], 'date', 'center'],
                ['time', $detail['created_time'] ?? '', 'time', 'center'],
                ['string', $detail['formatted_number'] ?? '', 'text', 'center'],
                ['string', $detail['customer_name'] ?? '', 'text', 'left'],
                ['string', $detail['customer_phone'] ?? '', 'text', 'left'],
                ['string', $itemSummary === '' ? '-' : $itemSummary, 'wrap', 'left'],
                ['number', (int) ($detail['item_count'] ?? 0), 'number', 'center'],
                ['number', $detail['order_total'] === null ? '' : (float) $detail['order_total'], 'money', 'right'],
                ['string', (string) ($detail['status'] ?? ''), 'status', 'center'],
            ];
        }

        $lastRow = count($rows);
        $autoFilter = $lastRow > 1 ? 'A1:J'.$lastRow : null;

        return $this->sheetXml($rows, [6, 12, 10, 16, 24, 18, 46, 11, 18, 16], 'A2', $autoFilter, 1);
    }

    /** @param array<int, array<int, mixed>> $rows */
    private function sheetXml(array $rows, array $widths, string $freezeCell, ?string $autoFilter, int $headerRow): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
        $xml .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="'.($headerRow === 1 ? 1 : 0).'" topLeftCell="'.$freezeCell.'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        if ($autoFilter !== null) {
            $xml .= '<autoFilter ref="'.$autoFilter.'"/>';
        }
        $xml .= '<cols>';
        foreach ($widths as $index => $width) {
            $column = $this->columnLetter($index + 1);
            $xml .= '<col min="'.($index + 1).'" max="'.($index + 1).'" width="'.$width.'" customWidth="1"/>';
        }
        $xml .= '</cols>';
        $xml .= '<sheetData>';

        foreach ($rows as $rowIndex => $row) {
            $excelRow = $rowIndex + 1;
            $xml .= '<row r="'.$excelRow.'">';

            if (is_string($row[0] ?? null) && str_starts_with($row[0], '__title__')) {
                // Title rows are handled separately below.
            }

            foreach ($row as $cellIndex => $cell) {
                if (! is_array($cell)) {
                    continue;
                }

                [$type, $value, $styleKey, $alignment] = array_pad($cell, 4, 'left');
                $column = $this->columnLetter($cellIndex + 1);
                $reference = $column.$excelRow;
                $styleId = $this->styleId($styleKey, $excelRow);

                if ($type === 'number' && $value === '') {
                    $xml .= '<c r="'.$reference.'" s="'.$styleId.'"/>';
                    continue;
                }

                if ($type === 'number' || $type === 'date' || $type === 'time' || $type === 'money') {
                    $numericValue = '';
                    if ($type === 'date') {
                        $numericValue = $this->dateSerial((string) $value);
                    } elseif ($type === 'time') {
                        $numericValue = $this->timeSerial((string) $value);
                    } else {
                        $numericValue = is_numeric($value) ? (string) $value : '';
                    }

                    if ($numericValue === '') {
                        $xml .= '<c r="'.$reference.'" s="'.$styleId.'" t="inlineStr"><is><t></t></is></c>';
                    } else {
                        $xml .= '<c r="'.$reference.'" s="'.$styleId.'" t="n"><v>'.$numericValue.'</v></c>';
                    }
                    continue;
                }

                $xml .= '<c r="'.$reference.'" s="'.$styleId.'" t="inlineStr"><is><t xml:space="preserve">'.$this->escape((string) $value).'</t></is></c>';
            }

            $xml .= '</row>';
        }

        $xml .= '</sheetData>';
        $xml .= '<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>';
        $xml .= '<printOptions horizontalCentered="1"/>';
        $xml .= '</worksheet>';

        return $xml;
    }

    /** @return array<int, array<int, mixed>> */
    private function titleRow(string $title, int $span): array
    {
        $row = [];
        $row[] = ['string', $title, 'title', 'left'];
        for ($i = 1; $i < $span; $i++) {
            $row[] = ['string', '', 'title', 'left'];
        }

        return $row;
    }

    /** @return array<int, array<int, mixed>> */
    private function headerRow(array $headers): array
    {
        $row = [];
        foreach ($headers as $header) {
            $row[] = ['string', $header, 'header', 'center'];
        }

        return $row;
    }

    /** @return array<int, array<int, mixed>> */
    private function labelValueRow(string $label, mixed $value, string $valueStyle = 'text'): array
    {
        return [
            ['string', $label, 'label', 'left'],
            ['string', is_scalar($value) ? (string) $value : '', $valueStyle, $valueStyle === 'money' || $valueStyle === 'number' ? 'right' : 'left'],
        ];
    }

    /** @return array<int, array<int, mixed>> */
    private function emptyRow(int $columns): array
    {
        $row = [];
        for ($i = 0; $i < $columns; $i++) {
            $row[] = ['string', '', 'text', 'left'];
        }

        return $row;
    }

    private function periodLabel(array $report): string
    {
        $start = (string) ($report['period_start'] ?? $report['date'] ?? '');
        $end = (string) ($report['period_end'] ?? $report['date'] ?? '');

        return $start === $end ? $start : $start.' s/d '.$end;
    }

    private function styleId(string $key, int $row): int
    {
        $suffix = $row % 2 === 0 ? 'Alt' : '';

        return match ($key.$suffix) {
            'title', 'titleAlt' => 19,
            'header', 'headerAlt' => 3,
            'label', 'labelAlt' => 4,
            'number', 'numberAlt' => $row % 2 === 0 ? 8 : 7,
            'date', 'dateAlt' => $row % 2 === 0 ? 10 : 9,
            'time', 'timeAlt' => $row % 2 === 0 ? 12 : 11,
            'money', 'moneyAlt' => $row % 2 === 0 ? 14 : 13,
            'wrap', 'wrapAlt' => $row % 2 === 0 ? 16 : 15,
            'status', 'statusAlt' => $row % 2 === 0 ? 18 : 17,
            default => $row % 2 === 0 ? 6 : 5,
        };
    }

    private function dateSerial(string $date): string
    {
        $value = \DateTime::createFromFormat('Y-m-d', $date);
        if (! $value instanceof \DateTime) {
            return '';
        }

        return (string) ((int) $value->format('U') / 86400 + 25569);
    }

    private function timeSerial(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $parts = explode(':', $value);
        if (count($parts) < 2) {
            return '';
        }

        $hours = (int) $parts[0];
        $minutes = (int) $parts[1];
        $seconds = (int) ($parts[2] ?? 0);

        return (string) (($hours * 3600 + $minutes * 60 + $seconds) / 86400);
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        while ($index > 0) {
            $index--;
            $letter = chr(65 + ($index % 26)).$letter;
            $index = intdiv($index, 26);
        }

        return $letter;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'
            .'<sheet name="Ringkasan" sheetId="1" r:id="rId1"/>'
            .'<sheet name="Detail Antrean" sheetId="2" r:id="rId2"/>'
            .'</sheets>'
            .'</workbook>';
    }

    private function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="3">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="14"/><color rgb="FF102344"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF102344"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFEAF3FF"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin"><color rgb="FFD7E7FF"/></left><right style="thin"><color rgb="FFD7E7FF"/></right><top style="thin"><color rgb="FFD7E7FF"/></top><bottom style="thin"><color rgb="FFD7E7FF"/></bottom><diagonal/></border>'
            .'</borders>'
            .'<numFmts count="3">'
            .'<numFmt numFmtId="164" formatCode="dd/mm/yyyy"/>'
            .'<numFmt numFmtId="165" formatCode="hh:mm:ss"/>'
            .'<numFmt numFmtId="166" formatCode="&quot;Rp&quot;#,##0.00"/>'
            .'</numFmts>'
            .'<cellXfs count="20">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyBorder="1"><alignment vertical="center"/></xf>' // 0 text
            .'<xf numFmtId="0" fontId="1" fillId="1" borderId="1" applyFont="1" applyFill="1" applyBorder="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' // 1 header
            .'<xf numFmtId="0" fontId="0" fillId="2" borderId="1" applyFill="1" applyBorder="1"><alignment vertical="center"/></xf>' // 2 alt text
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyBorder="1"><alignment horizontal="left" vertical="center"/></xf>' // 3 label
            .'<xf numFmtId="0" fontId="0" fillId="2" borderId="1" applyFill="1" applyBorder="1"><alignment horizontal="left" vertical="center"/></xf>' // 4 label alt
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyBorder="1"><alignment horizontal="right" vertical="center"/></xf>' // 5 number
            .'<xf numFmtId="0" fontId="0" fillId="2" borderId="1" applyFill="1" applyBorder="1"><alignment horizontal="right" vertical="center"/></xf>' // 6 number alt
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="1" applyNumberFormat="1" applyBorder="1"><alignment horizontal="center" vertical="center"/></xf>' // 7 date
            .'<xf numFmtId="164" fontId="0" fillId="2" borderId="1" applyNumberFormat="1" applyFill="1" applyBorder="1"><alignment horizontal="center" vertical="center"/></xf>' // 8 date alt
            .'<xf numFmtId="165" fontId="0" fillId="0" borderId="1" applyNumberFormat="1" applyBorder="1"><alignment horizontal="center" vertical="center"/></xf>' // 9 time
            .'<xf numFmtId="165" fontId="0" fillId="2" borderId="1" applyNumberFormat="1" applyFill="1" applyBorder="1"><alignment horizontal="center" vertical="center"/></xf>' // 10 time alt
            .'<xf numFmtId="166" fontId="0" fillId="0" borderId="1" applyNumberFormat="1" applyBorder="1"><alignment horizontal="right" vertical="center"/></xf>' // 11 money
            .'<xf numFmtId="166" fontId="0" fillId="2" borderId="1" applyNumberFormat="1" applyFill="1" applyBorder="1"><alignment horizontal="right" vertical="center"/></xf>' // 12 money alt
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyBorder="1"><alignment horizontal="left" vertical="top" wrapText="1"/></xf>' // 13 wrap
            .'<xf numFmtId="0" fontId="0" fillId="2" borderId="1" applyFill="1" applyBorder="1"><alignment horizontal="left" vertical="top" wrapText="1"/></xf>' // 14 wrap alt
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyBorder="1"><alignment horizontal="center" vertical="center"/></xf>' // 15 status
            .'<xf numFmtId="0" fontId="0" fillId="2" borderId="1" applyFill="1" applyBorder="1"><alignment horizontal="center" vertical="center"/></xf>' // 16 status alt
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" applyBorder="0"><alignment horizontal="left" vertical="center"/></xf>' // 17 text no border
            .'<xf numFmtId="0" fontId="0" fillId="2" borderId="0" applyFill="1" applyBorder="0"><alignment horizontal="left" vertical="center"/></xf>' // 18 alt no border
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" applyFont="1"><alignment horizontal="left" vertical="center"/></xf>' // 19 title
            .'</cellXfs>'
            .'</styleSheet>';
    }
}
