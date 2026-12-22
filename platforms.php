<?php
declare(strict_types=1);

// The keys in "types" are the common categories used by the calculator.
// The values are the exact labels in the original statements.
const PLATFORMS = [
    'modena' => [
        'name' => 'Modena Capital',
        'filename' => 'Modena',
        'export' => 'Cash Flow Statement',
        'sheet' => 'Transactions',
        'columns' => ['Transaction type','Date','Amount'],
        'date' => 'Date',
        'type' => 'Transaction type',
        'timed' => false,
        'types' => [
            'deposit' => 'Deposit', 'withdrawal' => 'Withdrawal',
            'interest' => 'Vault Daily Revenue', 'bonus' => 'Signup Bonus',
        ],
        'note' => 'Der Bestand umfasst alle Anlagebereiche („Vaults“) und das verfügbare Guthaben bei Modena. Überträge zwischen diesen Bereichen ändern den Gesamtbestand nicht.',
        'balanceRisk' => 'Nach Angaben von Modena unterliegt das Guthaben auf dem Verrechnungskonto der Plattform keiner gesetzlichen Einlagensicherung.',
        'riskSources' => [
            'Modena Capital, Risikohinweise, Abschnitte 8 und 9' => 'https://modena.capital/risk-statement-for-modena-capital/',
        ],
    ],
    'ffforest' => [
        'name' => 'FF Forest',
        'filename' => 'FFForest',
        'export' => 'FFForest_transactions',
        'periodPattern' => '/^FFForest_transactions_(\d{4}-\d{2}-\d{2})_(\d{4}-\d{2}-\d{2})\.xlsx$/iD',
        'sheet' => 'All Transactions',
        'columns' => ['Transaction ID','Currency','Amount','Type','Timestamp'],
        'date' => 'Timestamp',
        'type' => 'Type',
        'timed' => true,
        'types' => [
            'deposit' => 'deposit', 'withdrawal' => 'withdraw',
            'interest' => 'investment_interest', 'bonus' => 'cashback',
            'correction' => 'early_exit_clawback', 'investment' => 'investment',
            'repayment' => 'early_exit_payout',
        ],
        'note' => '„investment“ erfasst die Anlage von Guthaben, „early_exit_payout“ die vorzeitige Rückzahlung auf das Plattformkonto. Beide Buchungen sind interne Umbuchungen. Rückbelastungen aus dem vorzeitigen Ausstieg („early_exit_clawback“) mindern den Ertragsbestand.',
        'balanceRisk' => 'Bei einem Ausfall von FF Forest greift für das Guthaben auf dem Verrechnungskonto der Plattform keine gesetzliche Einlagensicherung.',
        'riskSources' => [
            'FF Forest, Anlagevertrag, Ziffer 5.7' => 'https://ff-forest.com/en/investment-agreement',
            'Latvijas Banka, Einlagensicherung' => 'https://www.bank.lv/en/operational-areas/customer-protection/operation-of-guarantee-funds',
            'Latvijas Banka, Mitteilung zu FF Forest vom 11.12.2026' => 'https://www.bank.lv/en/news-and-events/news-and-articles/news/17897-latvijas-banka-imposes-a-fine-on-sia-ff-forest-by-concluding-an-administrative-agreement',
        ],
    ],
];

function part(PharData $book, string $path): SimpleXMLElement {
    if (!isset($book[$path]) || $book[$path]->getSize() > 12000000) {
        throw new InvalidArgumentException('XLSX-Bestandteil fehlt oder ist zu groß: '.$path);
    }
    $xml = $book[$path]->getContent();
    if (stripos($xml, '<!DOCTYPE') !== false || str_contains($xml, "\0")) {
        throw new InvalidArgumentException('Unzulässiges XML.');
    }
    $result = @simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
    if ($result === false) throw new InvalidArgumentException('Defektes Tabellen-XML.');
    return $result;
}

function readStatement(string $file, array $platform): array {
    $book = new PharData($file, 0, null, Phar::ZIP);
    $sheets = part($book, 'xl/workbook.xml')->sheets->sheet;
    if (count($sheets) !== 1 || (string)$sheets[0]['name'] !== $platform['sheet']) {
        throw new InvalidArgumentException("Für {$platform['name']} wird das Blatt „{$platform['sheet']}“ erwartet. Bitte Plattform und Datei prüfen.");
    }
    $strings = [];
    if (isset($book['xl/sharedStrings.xml'])) {
        foreach (part($book, 'xl/sharedStrings.xml')->si as $item) {
            $strings[] = (string)$item->t;
        }
    }
    $rows = $ids = [];
    $sheet = part($book, 'xl/worksheets/sheet1.xml');
    $expected = 1;
    $columns = $platform['columns'];
    $letters = array_slice(range('A','Z'),0,count($columns));
    foreach ($sheet->sheetData->row as $row) {
        $n = (int)$row['r'];
        if ($n !== $expected++) throw new InvalidArgumentException("Unerwartete Zeilennummer $n.");
        $values = [];
        foreach ($row->c as $cell) {
            $col = preg_replace('/\d+$/', '', (string)$cell['r']);
            if (isset($cell->f) || !in_array($col, $letters, true) || isset($values[$col])) {
                throw new InvalidArgumentException("Zeile $n enthält unerwartete Spalten oder Formeln.");
            }
            $v = (string)$cell->v;
            $values[$col] = match ((string)$cell['t']) {
                's' => ctype_digit($v) ? ($strings[(int)$v] ?? '') : '',
                'str', 'n', '' => $v,
                default => throw new InvalidArgumentException("Unbekanntes Zellformat in Zeile $n.")
            };
        }
        ksort($values);
        if (count($values) !== count($columns)) throw new InvalidArgumentException("Unvollständige Zeile $n.");
        if ($n === 1) {
            if (array_values($values) !== $columns) {
                throw new InvalidArgumentException("Spalten passen nicht zu {$platform['name']}.");
            }
            continue;
        }
        try {
            $record = normalizeBooking(array_combine($columns,$values),$platform,$n);
            $id = $record[4];
            if ($id !== null) {
                if (isset($ids[$id])) throw new InvalidArgumentException("Doppelte Transaktions-ID (siehe Zeile {$ids[$id]}).");
                $ids[$id] = $n;
            }
            $rows[] = $record;
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException("Zeile $n: ".$e->getMessage());
        }
    }
    if (!$rows) throw new InvalidArgumentException('Keine Buchungen gefunden.');
    return $rows;
}

function normalizeBooking(array $data, array $platform, int $n): array {
    if (isset($data['Currency']) && $data['Currency'] !== 'EUR') {
        throw new InvalidArgumentException('Nur EUR wird unterstützt.');
    }
    $id = $data['Transaction ID'] ?? null;
    if ($id !== null && !ctype_digit($id)) throw new InvalidArgumentException('Ungültige Transaktions-ID.');
    $label = $data[$platform['type']];
    $type = array_search($label,$platform['types'],true);
    if ($type === false) throw new InvalidArgumentException("Unbekannte Buchungsart „{$label}“.");
    $date = $data[$platform['date']];
    $format = $platform['timed'] ? 'Y-m-d H:i:s' : 'Y-m-d';
    $time = DateTimeImmutable::createFromFormat('!'.$format,$date,new DateTimeZone('UTC'));
    if (!$time || $time->format($format) !== $date) throw new InvalidArgumentException('Ungültiges Buchungsdatum.');
    $amount = units($data['Amount']);
    if (in_array($type,['withdrawal','investment','correction'],true) !== ($amount < 0)) {
        throw new InvalidArgumentException("Vorzeichen für „{$label}“ prüfen.");
    }
    return [$date,$type,$amount,$n,$id];
}
