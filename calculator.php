<?php
declare(strict_types=1);

// All account amounts are integers in units of EUR 0.0001.
const TYPES = ['deposit','withdrawal','interest','bonus','correction','investment','repayment'];

function units(string $value): int {
    if (!preg_match('/^(-?)(\d{1,9})(?:[.,](\d{1,4}))?$/D', $value, $m)) {
        throw new InvalidArgumentException('Ungültiger Betrag oder mehr als vier Nachkommastellen.');
    }
    return ($m[1] === '-' ? -1 : 1) * ((int)$m[2]*10000 + (int)str_pad($m[3] ?? '', 4, '0'));
}

function calculate(array $rows, int $year, bool $includeBonus, bool $withdrawFirst): array {
    // Full timestamps sort chronologically. For ties use the transaction ID
    // when available, otherwise the chosen order for date-only statements.
    $key = fn($r) => [$r[0], $r[4] ?? ($r[1] === 'withdrawal' ? ($withdrawFirst ? 0 : 2) : 1)];
    usort($rows, fn($a,$b) => $key($a) <=> $key($b));
    $first = $rows[0][0];
    $last = $rows[array_key_last($rows)][0];
    $year = $year ?: (int)substr($last,0,4);
    if ($year < (int)substr($first,0,4) || $year > (int)substr($last,0,4)) {
        throw new InvalidArgumentException('Das gewählte Jahr liegt außerhalb des Exports.');
    }
    $capital = $income = $paid = $count = 0;
    $totals = array_fill_keys(TYPES,0);
    $opening = [0,0];
    $payments = $ledger = [];
    $invested = 0;
    foreach ($rows as $record) {
        [$date,$type,$amount,$n] = $record;
        $id = $record[4] ?? null;
        $y = (int)substr($date,0,4);
        if ($y > $year) break;
        $share = 0;
        if ($type === 'withdrawal') {
            $out = -$amount;
            $balance = $capital + $income;
            if ($out > $balance) throw new InvalidArgumentException("Zeile $n: Auszahlung übersteigt den Bestand. Historie und Tagesreihenfolge prüfen.");
            // Round once per withdrawal, never round the percentage for calculation.
            $share = (int)bcadd(bcdiv(bcmul((string)$out,(string)$income,0),(string)$balance,1),'0.5',0);
            if ($y === $year) {
                $payments[] = [$n,$date,$capital,$income,$balance,$out,$share,$id];
                $paid += $share;
            }
            $capital -= $out - $share;
            $income -= $share;
        } elseif ($type === 'deposit' || ($type === 'bonus' && !$includeBonus)) {
            $capital += $amount;
        } elseif ($type === 'investment' || $type === 'repayment') {
            $invested -= $amount;
            if ($invested < 0) throw new InvalidArgumentException("Zeile $n: Rückzahlung ohne ausreichende Investitionen. Bitte die gesamte Historie hochladen.");
        } elseif (in_array($type,['interest','bonus','correction'],true)) {
            $income += $amount;
            if ($income < 0) throw new InvalidArgumentException("Zeile $n: Rückbelastung übersteigt den Ertragsbestand. Manuelle Prüfung erforderlich.");
        } else {
            throw new InvalidArgumentException("Zeile $n: Unbekannte Kategorie.");
        }
        if ($invested > $capital + $income) {
            throw new InvalidArgumentException("Zeile $n: Unzureichendes Guthaben. Bitte die vollständige Historie prüfen.");
        }
        if ($y < $year) $opening = [$capital,$income];
        else {
            $count++;
            $totals[$type] += $amount;
        }
        $ledger[] = [$n,$date,$type,$amount,$share,$capital,$income,$id];
    }
    return compact('first','last','year','opening','capital','income','totals','payments','paid','count','ledger','invested');
}

function estimate(int $paid, int $allowance, int $church): array {
    $base = max(0, $paid - $allowance);
    // Tax amounts in cents. Church tax rate as an integer percentage.
    $den = 400 + $church;
    $tax = intdiv($base + intdiv($den,2), $den);
    $soli = intdiv($base * 55, $den * 1000);
    $religion = intdiv($base * $church + 50*$den, 100*$den);
    return [$base,$tax,$soli,$religion];
}
