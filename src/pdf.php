<?php

declare(strict_types=1);

function pdf_is_absolute_path(string $p): bool
{
    return $p !== '' && ($p[0] === '/' || $p[0] === '\\' || preg_match('#^[A-Za-z]:[\\\\/]#', $p) === 1);
}

function pdf_font_candidates(): array
{
    $candidates = [];
    $configured = (string) cfg('pdf.font', '');
    if ($configured !== '') {
        $candidates[] = pdf_is_absolute_path($configured) ? $configured : APP_ROOT . '/' . $configured;
    }
    foreach ((array) cfg('pdf.fonts', []) as $path) {
        $path = (string) $path;
        if ($path !== '') {
            $candidates[] = pdf_is_absolute_path($path) ? $path : APP_ROOT . '/' . $path;
        }
    }
    return array_values(array_unique($candidates));
}

function pdf_font_path(): ?string
{
    foreach (pdf_font_candidates() as $path) {
        if (is_file($path) && is_readable($path)) {
            return $path;
        }
    }
    return null;
}

function pdf_font_bytes(): string
{
    $path = pdf_font_path();
    if ($path === null) {
        throw new RuntimeException('Не найден файл шрифта. Положите fonts/DejaVuSans.ttf. Проверенные пути: '
            . implode('; ', pdf_font_candidates()));
    }
    $bytes = file_get_contents($path);
    if ($bytes === false || strlen($bytes) < 12) {
        throw new RuntimeException('Файл шрифта пуст или повреждён: ' . $path);
    }
    $sig = substr($bytes, 0, 4);
    if ($sig === 'OTTO') {
        throw new RuntimeException('Файл ' . basename($path) . ' — OpenType/CFF. Нужен TrueType (.ttf): DejaVu Sans или Liberation Sans.');
    }
    if ($sig === 'wOFF' || $sig === 'wOF2') {
        throw new RuntimeException('Файл ' . basename($path) . ' — веб-шрифт WOFF. Нужен обычный TrueType (.ttf).');
    }
    if ($sig === 'ttcf') {
        throw new RuntimeException('Файл ' . basename($path) . ' — коллекция шрифтов TTC. Нужен одиночный TrueType (.ttf).');
    }
    if ($sig !== "\x00\x01\x00\x00" && $sig !== 'true') {
        throw new RuntimeException('Файл ' . basename($path) . ' не является TrueType-шрифтом.');
    }
    return $bytes;
}

final class Pdf
{
    private Ttf $font;
    private string $fontBytes;
    private string $fontName = 'EmbeddedSans';
    private array $pages = [];
    private int $pageIndex = -1;
    private array $usedGids = [];
    private array $gidToUnicode = [];

    public function __construct()
    {
        $this->fontBytes = pdf_font_bytes();
        $this->font = new Ttf($this->fontBytes);
        $this->addPage();
    }

    public function font(): Ttf
    {
        return $this->font;
    }

    public function addPage(): void
    {
        $this->pages[] = [];
        $this->pageIndex++;
    }

    private function encode(string $text): string
    {
        $hex = '';
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
            $cp = mb_ord($ch, 'UTF-8');
            if ($cp === false) {
                continue;
            }
            $gid = $this->font->gid($cp);
            $this->usedGids[$gid] = true;
            if (!isset($this->gidToUnicode[$gid]) && $cp <= 0xFFFF) {
                $this->gidToUnicode[$gid] = $cp;
            }
            $hex .= sprintf('%04X', $gid);
        }
        return $hex;
    }

    public function text(float $x, float $y, int $size, string $text, bool $bold = false): void
    {
        $hex = $this->encode($text);
        if ($hex === '') {
            return;
        }
        $ops = 'BT';
        $ops .= $bold ? ' 2 Tr ' . sprintf('%.2F', $size * 0.02) . ' w 0 G' : ' 0 Tr';
        $ops .= ' 0 g';
        $ops .= sprintf(' /F1 %d Tf %.2F %.2F Td', $size, $x, $y);
        $ops .= ' <' . $hex . '> Tj ET';
        $this->pages[$this->pageIndex][] = $ops;
    }

    public function line(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->pages[$this->pageIndex][] = sprintf('0.6 w 0.55 G %.2F %.2F m %.2F %.2F l S 0 G', $x1, $y1, $x2, $y2);
    }

    private function widthArray(): string
    {
        $gids = array_keys($this->usedGids);
        sort($gids);
        $parts = [];
        $i = 0;
        $n = count($gids);
        while ($i < $n) {
            $start = $gids[$i];
            $widths = [$this->font->toPdf($this->font->advance($start))];
            $j = $i + 1;
            while ($j < $n && $gids[$j] === $gids[$j - 1] + 1) {
                $widths[] = $this->font->toPdf($this->font->advance($gids[$j]));
                $j++;
            }
            $parts[] = $start . ' [' . implode(' ', $widths) . ']';
            $i = $j;
        }
        return '[' . implode(' ', $parts) . ']';
    }

    private function toUnicode(): string
    {
        $pairs = [];
        foreach ($this->gidToUnicode as $gid => $cp) {
            $pairs[] = sprintf('<%04X> <%04X>', $gid, $cp);
        }
        if ($pairs === []) {
            $pairs[] = '<0000> <0020>';
        }
        $blocks = '';
        foreach (array_chunk($pairs, 100) as $chunk) {
            $blocks .= count($chunk) . " beginbfchar\n" . implode("\n", $chunk) . "\nendbfchar\n";
        }
        return "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n"
            . "/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n"
            . "/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n"
            . "1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n"
            . $blocks . "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
    }

    public function output(): string
    {
        $raw = $this->fontBytes;
        $compressed = function_exists('gzcompress') ? gzcompress($raw, 6) : false;
        $fontStream = $compressed !== false ? $compressed : $raw;
        $fontFilter = $compressed !== false ? ' /Filter /FlateDecode' : '';
        $tu = $this->toUnicode();
        $f = $this->font;
        $bbox = '[' . $f->toPdf($f->bbox[0]) . ' ' . $f->toPdf($f->bbox[1]) . ' '
            . $f->toPdf($f->bbox[2]) . ' ' . $f->toPdf($f->bbox[3]) . ']';
        $flags = $f->italicAngle !== 0 ? 68 : 4;
        $n = count($this->pages);
        $kids = implode(' ', array_map(static fn (int $i): string => (8 + 2 * $i) . ' 0 R', range(0, $n - 1)));

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            "<< /Type /Pages /Kids [{$kids}] /Count {$n} >>",
            "<< /Type /Font /Subtype /Type0 /BaseFont /{$this->fontName} /Encoding /Identity-H /DescendantFonts [4 0 R] /ToUnicode 7 0 R >>",
            "<< /Type /Font /Subtype /CIDFontType2 /BaseFont /{$this->fontName} /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor 5 0 R /CIDToGIDMap /Identity /DW 1000 /W " . $this->widthArray() . ' >>',
            "<< /Type /FontDescriptor /FontName /{$this->fontName} /Flags {$flags} /FontBBox {$bbox} /ItalicAngle {$f->italicAngle} /Ascent " . $f->toPdf($f->ascent) . ' /Descent ' . $f->toPdf($f->descent) . ' /CapHeight ' . $f->toPdf($f->capHeight) . ' /StemV 80 /FontFile2 6 0 R >>',
            '<< /Length ' . strlen($fontStream) . ' /Length1 ' . strlen($raw) . $fontFilter . " >>\nstream\n" . $fontStream . "\nendstream",
            '<< /Length ' . strlen($tu) . " >>\nstream\n" . $tu . "\nendstream",
        ];
        foreach ($this->pages as $i => $ops) {
            $stream = implode("\n", $ops);
            $contentNum = 9 + 2 * $i;
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> '
                . "/Contents {$contentNum} 0 R >>";
            $objects[] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
        }

        $out = "%PDF-1.5\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($out);
            $out .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($out);
        $count = count($objects) + 1;
        $out .= "xref\n0 {$count}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $out .= sprintf('%010d 00000 n ', $offset) . "\n";
        }
        $out .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
        return $out;
    }
}

function pdf_wrap_line(string $line, Ttf $font, float $maxWidth, int $size): array
{
    if ($line === '') {
        return [''];
    }
    $spaceW = $font->stringWidth(' ', $size) ?: $size * 0.3;
    $result = [];
    $current = '';
    $currentW = 0.0;
    foreach (explode(' ', $line) as $word) {
        if ($word === '') {
            continue;
        }
        $wordW = $font->stringWidth($word, $size);
        if ($current !== '' && $currentW + $spaceW + $wordW > $maxWidth) {
            $result[] = $current;
            $current = '';
            $currentW = 0.0;
        }
        if ($wordW > $maxWidth) {
            if ($current !== '') {
                $result[] = $current;
                $current = '';
                $currentW = 0.0;
            }
            $piece = '';
            $pieceW = 0.0;
            foreach (preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
                $cw = $font->stringWidth($ch, $size);
                if ($piece !== '' && $pieceW + $cw > $maxWidth) {
                    $result[] = $piece;
                    $piece = '';
                    $pieceW = 0.0;
                }
                $piece .= $ch;
                $pieceW += $cw;
            }
            $current = $piece;
            $currentW = $pieceW;
            continue;
        }
        if ($current === '') {
            $current = $word;
            $currentW = $wordW;
        } else {
            $current .= ' ' . $word;
            $currentW += $spaceW + $wordW;
        }
    }
    $result[] = $current;
    return $result;
}

function build_pdf(array $lines): string
{
    $pdf = new Pdf();
    $font = $pdf->font();
    $y = 806.0;
    $page = 1;
    $first = true;
    foreach ($lines as $line) {
        $size = $first ? 14 : 11;
        foreach (pdf_wrap_line((string) $line, $font, 511.0, $size) as $i => $chunk) {
            if ($y < 56) {
                $pdf->text(42, 30, 9, 'АИС «Спортзал» — страница ' . $page);
                $pdf->addPage();
                $page++;
                $y = 806.0;
            }
            $pdf->text(42, $y, $size, $chunk, $first && $i === 0);
            if ($first && $i === 0) {
                $pdf->line(42, $y - 8, 553, $y - 8);
                $y -= 8;
            }
            $y -= 18;
        }
        $first = false;
    }
    $pdf->text(42, 30, 9, 'АИС «Спортзал» — страница ' . $page);
    return $pdf->output();
}

function replace_placeholders(string $line, array $vars): string
{
    foreach ($vars as $key => $value) {
        $line = str_replace('{{' . $key . '}}', (string) ($value ?? '—'), $line);
    }
    return $line;
}

function render_template(string $body, array $scalars, array $rows): array
{
    $lines = [];
    $rowTemplate = [];
    $inRows = false;
    foreach (preg_split('/\r\n|\r|\n/', $body) as $line) {
        if (trim($line) === '{{ROWS}}') {
            $inRows = true;
            continue;
        }
        if (trim($line) === '{{ENDROWS}}') {
            $inRows = false;
            foreach ($rows as $row) {
                foreach ($rowTemplate as $tpl) {
                    $lines[] = replace_placeholders($tpl, $row);
                }
            }
            $rowTemplate = [];
            continue;
        }
        if ($inRows) {
            $rowTemplate[] = $line;
            continue;
        }
        $lines[] = replace_placeholders($line, $scalars);
    }
    return $lines;
}

function template_defaults(): array
{
    return [
        'client_card' => [
            'title' => 'Карточка клиента',
            'body' => <<<'TXT'
КАРТОЧКА КЛИЕНТА
ФИО: {{fio}}
Телефон: {{phone}}
Электронная почта: {{email}}
Дата рождения: {{birth_date}}
Пол: {{gender}}
Дата регистрации: {{registration_date}}
Статус: {{status_label}}
Абонементов: {{subscriptions_count}}
Посещений: {{visits_count}}

Абонементы:
{{ROWS}}
{{number}} | {{activity_title}} | {{period}} | посещений {{visits_used}} из {{visits_limit}} | {{state_label}}
{{ENDROWS}}

Сформировано: {{generated_at}}. АИС «Спортзал»
TXT,
        ],
        'visits_certificate' => [
            'title' => 'Справка о посещениях',
            'body' => <<<'TXT'
СПРАВКА О ПОСЕЩЕНИЯХ
Клиент: {{fio}}
Телефон: {{phone}}
Период: {{period}}
Всего посещений: {{visits_count}}

Посещения:
{{ROWS}}
{{visit_date}} {{check_in_time}} | {{activity_title}} | зал {{hall_number}} | {{trainer_fio}}
{{ENDROWS}}

Сформировано: {{generated_at}}. АИС «Спортзал»
TXT,
        ],
        'hall_load_report' => [
            'title' => 'Отчёт по загрузке залов',
            'body' => <<<'TXT'
ОТЧЁТ ПО ЗАГРУЗКЕ ЗАЛОВ
Период: {{period}}
Всего залов: {{halls_count}}
Всего посещений: {{visits_total}}

{{ROWS}}
Зал {{hall_number}}: занятий {{activities_count}}, посещений {{visits_count}}, мест {{capacity_total}}, загрузка {{load_percent}}%
{{ENDROWS}}

АИС «Спортзал»
TXT,
        ],
    ];
}

function document_payload(string $type, array $params): array
{
    $stmt = db()->prepare('SELECT * FROM doc_templates WHERE code = ?');
    $stmt->execute([$type]);
    $template = $stmt->fetch();
    if (!$template) {
        throw new RuntimeException('Шаблон «' . $type . '» не найден. Импортируйте sql/schema_and_data.sql.');
    }
    $scalars = ['generated_at' => date('d.m.Y H:i')];
    $rows = [];

    if ($type === 'client_card') {
        $data = client_summary((int) ($params['client_id'] ?? 0));
        if ($data === []) {
            throw new RuntimeException('Клиент не найден.');
        }
        $c = $data['client'];
        $scalars += [
            'fio' => fio($c),
            'phone' => $c['phone'],
            'email' => $c['email'] ?? '—',
            'birth_date' => fmt_date($c['birth_date']),
            'gender' => $c['gender'] === 'м' ? 'Мужской' : 'Женский',
            'registration_date' => fmt_date($c['registration_date']),
            'status_label' => status_label((string) $c['status'], 'clients'),
            'subscriptions_count' => count($data['subscriptions']),
            'visits_count' => count(array_filter($data['visits'], static fn (array $v): bool => $v['status'] === 'present')),
        ];
        foreach ($data['subscriptions'] as $s) {
            $rows[] = [
                'number' => $s['number'],
                'activity_title' => $s['activity_title'],
                'period' => fmt_date($s['date_start']) . ' — ' . fmt_date($s['date_end']),
                'visits_used' => $s['visits_used'],
                'visits_limit' => $s['visits_limit'],
                'state_label' => $s['state_label'],
            ];
        }
        $filename = 'client_card_' . (int) $c['id'] . '.pdf';
    } elseif ($type === 'visits_certificate') {
        $data = client_summary((int) ($params['client_id'] ?? 0));
        if ($data === []) {
            throw new RuntimeException('Клиент не найден.');
        }
        $from = (string) ($params['from'] ?? date('Y-m-01'));
        $to = (string) ($params['to'] ?? date('Y-m-d'));
        $visits = array_values(array_filter(
            $data['visits'],
            static fn (array $v): bool => $v['status'] === 'present' && $v['visit_date'] >= $from && $v['visit_date'] <= $to
        ));
        $visits = array_reverse($visits);
        $scalars += [
            'fio' => fio($data['client']),
            'phone' => $data['client']['phone'],
            'period' => fmt_date($from) . ' — ' . fmt_date($to),
            'visits_count' => count($visits),
        ];
        foreach ($visits as $v) {
            $rows[] = [
                'visit_date' => fmt_date($v['visit_date']),
                'check_in_time' => fmt_time($v['check_in_time']),
                'activity_title' => $v['activity_title'],
                'hall_number' => $v['hall_number'],
                'trainer_fio' => $v['trainer_fio'],
            ];
        }
        $filename = 'visits_certificate_' . (int) $data['client']['id'] . '.pdf';
    } else {
        $from = (string) ($params['from'] ?? date('Y-m-01'));
        $to = (string) ($params['to'] ?? date('Y-m-d'));
        $rows = hall_load($from, $to);
        $scalars += [
            'period' => fmt_date($from) . ' — ' . fmt_date($to),
            'halls_count' => count($rows),
            'visits_total' => array_sum(array_map(static fn (array $r): int => (int) $r['visits_count'], $rows)),
        ];
        foreach ($rows as &$row) {
            $row['load_percent'] = $row['load_percent'] ?? 0;
        }
        unset($row);
        $filename = 'hall_load_report_' . date('Ymd_His') . '.pdf';
    }

    return ['lines' => render_template((string) $template['body'], $scalars, $rows), 'filename' => $filename];
}