<?php
declare(strict_types=1);
if (!isset($result)) exit;
extract($result, EXTR_SKIP);
$types = $platform['types'];
$out = -$totals['withdrawal'];
$bonus = $totals['bonus'];
$netIncome = $totals['interest'] + $totals['correction'] + ($includeBonus ? $bonus : 0);
$end = $capital + $income;
$lastIncluded = $ledger ? $ledger[array_key_last($ledger)][1] : null;
$caption = $platform['name'].' · Anlage KAP · '.$year;
?>
<article lang="de">
<section>
<header class="heading">
<p class="eyebrow">Einkommensteuer <?=$year?> · Ergänzung zur Anlage KAP</p>
<h1>Ermittlung der Kapitalerträge</h1>
<p class="platform"><?=h($platform['name'])?></p>
<?php if ($name !== '' || $ref !== ''): ?>
<p class="identity"><?php if ($name !== ''): ?><?=h($name)?><?php endif ?><?php if ($name !== '' && $ref !== ''): ?> · <?php endif ?><?php if ($ref !== ''): ?>Steuernummer <?=h($ref)?><?php endif ?></p>
<?php endif ?>
</header>
<div class="result">
<div>Angesetzter Kapitalertrag <?=$year?> vor Sparer-Pauschbetrag</div>
<strong><?=cents(intdiv($paid+50,100))?></strong>
</div>
<p><?php if ($payments): ?>Im Jahr <?=$year?> <?=count($payments)===1?'erfolgte eine Auszahlung':'erfolgten '.count($payments).' Auszahlungen'?> auf das Girokonto. Von insgesamt <?=eur($out)?> € entfallen <?=eur($out-$paid)?> € auf die Rückzahlung von Kapital und <b><?=eur($paid)?> € auf Erträge</b>. Der oben ausgewiesene Ertrag ist auf Cent gerundet.<?php else: ?>Im Veranlagungszeitraum enthält der Auszug keine Auszahlung auf das Girokonto. Der ausgezahlte Ertragsanteil beträgt daher 0,00 €.<?php endif ?></p>

<h2>1. Ermittlung des Zuflusses</h2>
<p>Nach der hier zugrunde gelegten Auslegung des Zuflussprinzips (§ 11 Abs. 1 EStG) werden die Kapitalerträge (§ 20 EStG) anteilig bei Auszahlung auf das Girokonto erfasst. Gutschriften auf der Plattform erhöhen zunächst den Ertragsbestand. Die nach einer Auszahlung verbleibenden Erträge werden fortgeführt.</p>
<p><?=h($platform['balanceRisk'] ?? 'Eine Gutschrift auf dem Verrechnungskonto der Plattform begründet für sich allein keinen Schutz durch die gesetzliche Einlagensicherung. Diese setzt eine entschädigungsfähige Einlage bei einem Kreditinstitut voraus.')?> Auch für bereits gutgeschriebene Beträge besteht bis zur Auszahlung ein Verlustrisiko.</p>
<p>Als Auszahlungen wurden die Buchungen „<?=h($types['withdrawal'])?>“ zum jeweiligen Buchungsdatum der Plattform berücksichtigt. <?=h($platform['note'])?></p>
<?php if (isset($types['bonus'])): ?>
<p><?php if ($includeBonus): ?>Die Gutschriften der Kategorie „<?=h($types['bonus'])?>“ gehen zusammen mit den Zinsen in den Ertragsbestand ein.<?php else: ?>Die Gutschriften der Kategorie „<?=h($types['bonus'])?>“ werden separat ausgewiesen und bei der Aufteilung der Auszahlungen dem Kapital zugerechnet. Sie gehen nicht in den Ertragsbestand ein.<?php endif ?></p>
<?php endif ?>

<h2>2. Entwicklung des Plattformbestands in Euro</h2>
<p>Der Anfangsbestand ergibt sich aus den Buchungen vor dem 1. Januar <?=$year?>. Die Rechnung beginnt mit dem ersten Eintrag des Exports bei null. Abgänge sind mit negativem Vorzeichen ausgewiesen.</p>
<div class="scroll"><table class="balances">
<thead><tr><th>Position und Buchungsart</th><th>Kapital</th><th>Erträge</th><th>Gesamt</th></tr></thead>
<tbody>
<?php
$positions = [
    ['Anfangsbestand',...$opening],
    ['Einzahlungen ('.$types['deposit'].')',$totals['deposit'],0],
    ['Zinsen ('.$types['interest'].')',0,$totals['interest']],
];
if (isset($types['bonus'])) $positions[] = ['Boni ('.$types['bonus'].')',$includeBonus?0:$bonus,$includeBonus?$bonus:0];
if (isset($types['correction'])) $positions[] = ['Korrekturen ('.$types['correction'].')',0,$totals['correction']];
$positions[] = ['Auszahlungen ('.$types['withdrawal'].')',$paid-$out,-$paid];
foreach ($positions as [$label,$k,$e]): ?>
<tr><td><?=h($label)?></td><td><?=eur($k)?></td><td><?=eur($e)?></td><td><?=eur($k+$e)?></td></tr>
<?php endforeach ?>
<tr class="total"><th>Endbestand</th><th><?=eur($capital)?></th><th><?=eur($income)?></th><th><?=eur($end)?></th></tr>
</tbody></table></div>
<?php if (isset($types['investment'])): ?>
<p>Im Jahr <?=$year?> wurden <?=eur(-$totals['investment'])?> € angelegt und <?=eur($totals['repayment'])?> € intern zurückgezahlt. Der Endbestand umfasst <?=eur($invested)?> € investiertes Kapital und <?=eur($end-$invested)?> € verfügbares Guthaben.</p>
<?php endif ?>
<p class="reconciliation"><b>Abgleich der Erträge</b><br><?=eur($opening[1])?> € Anfangsbestand <?= $netIncome < 0 ? '−' : '+' ?> <?=eur(abs($netIncome))?> € <?= $netIncome < 0 ? 'Abgang' : 'Zugang' ?> <?=$year?> − <?=eur($income)?> € Endbestand = <b><?=eur($paid)?> € ausgezahlter Ertrag</b>.</p>
</section>

<section class="break">
<p class="eyebrow"><?=h($caption)?></p>
<h2>3. Berechnung der einzelnen Auszahlungen</h2>
<p>Die Ertragsquote ergibt sich aus dem Verhältnis des Ertragsbestands zum Gesamtbestand unmittelbar vor jeder Auszahlung. Der Ertragsanteil der Auszahlung mindert den Ertragsbestand. Der übrige Betrag mindert als Kapitalrückzahlung den Kapitalbestand.</p>
<p class="formula">Ausgezahlter Ertrag = Auszahlung × Ertragsbestand vor Auszahlung ÷ Gesamtbestand vor Auszahlung</p>
<p><?php if ($platform['timed']): ?>Die Buchungen folgen dem Zeitstempel der Plattform, bei gleicher Uhrzeit der aufsteigenden Transaktions-ID.<?php else: ?>Der Export enthält Tagesdaten ohne Uhrzeiten. Bei gleichem Datum wurden <?=$withdrawFirst?'Auszahlungen vor Gutschriften':'Gutschriften vor Auszahlungen'?> berücksichtigt.<?php endif ?> Die Berechnung verwendet die ungerundete Quote. Der Ertragsanteil wird je Auszahlung kaufmännisch auf vier Nachkommastellen gerundet.</p>
<div class="scroll"><table class="payouts">
<caption>Beträge in Euro · Bestände jeweils vor der Auszahlung · Zeile im Originalexport</caption>
<thead><tr><th>Datum</th><th>Zeile</th><th>Kapital</th><th>Erträge</th><th>Gesamt</th><th>Quote<br>in %</th><th>Auszahlung</th><th>davon<br>Kapital</th><th>davon<br>Ertrag</th></tr></thead>
<tbody>
<?php foreach ($payments as [$n,$date,$k,$e,$sum,$amount,$share]): ?>
<tr><td><?=day(substr($date,0,10))?></td><td><?=$n?></td><td><?=eur($k)?></td><td><?=eur($e)?></td><td><?=eur($sum)?></td><td><?=number_format(100*$e/$sum,5,',','.')?></td><td><?=eur($amount)?></td><td><?=eur($amount-$share)?></td><td><?=eur($share)?></td></tr>
<?php endforeach ?>
<tr class="total"><th colspan="6">Summe <?=$year?></th><th><?=eur($out)?></th><th><?=eur($out-$paid)?></th><th><?=eur($paid)?></th></tr>
</tbody></table></div>
<?php if ($payments):
    [$line,$date,, $before,$balance,$amount,$share] = $payments[0]; ?>
<p class="example"><b>Rechenbeispiel zur Auszahlung vom <?=day(substr($date,0,10))?> (Zeile <?=$line?>)</b><br>
<?=eur($amount)?> € × <?=eur($before)?> € ÷ <?=eur($balance)?> € = <?=eur($share)?> € Ertrag nach Rundung.<br>
<?=eur($amount)?> € − <?=eur($share)?> € = <?=eur($amount-$share)?> € Kapitalrückzahlung.</p>
<?php endif ?>
<div class="evidence">
<h2>4. Datengrundlage</h2>
<p><?=h($platform['name'])?> · <?=h($filename)?> · Tabellenblatt „<?=h($platform['sheet'])?>“<br>
<?php if (isset($platform['periodPattern']) && preg_match($platform['periodPattern'],$filename,$period)): ?>
Exportzeitraum laut Dateiname vom <?=day($period[1])?> bis <?=day($period[2])?>.<br>
<?php endif ?>
<?php if ($lastIncluded): ?>Buchungen vom <?=day(substr($first,0,10))?> bis <?=day(substr($lastIncluded,0,10))?> · <?php endif ?><?=$count?> <?=$count===1?'Buchung':'Buchungen'?> im Steuerjahr <?=$year?>.</p>
<?php if (!empty($platform['riskSources'])): ?>
<p class="sources">Quellen zur Einlagensicherung und zum Verrechnungskonto<br>
<?php foreach ($platform['riskSources'] as $label => $url): ?>
<a href="<?=h($url)?>"><?=h($label)?></a><br>
<?php endforeach ?>
</p>
<?php endif ?>
<small>Prüfsumme der Originaldatei (SHA-256) · <?=h($hash)?></small>
</div>
</section>

<?php if ($details): ?>
<section class="break">
<p class="eyebrow"><?=h($caption)?></p>
<h2>Anhang · Buchungsjournal in Euro</h2>
<p>Das Journal enthält die Buchungen einschließlich der Vorjahre in Rechenreihenfolge. Die Zeilennummern beziehen sich auf das Tabellenblatt „<?=h($platform['sheet'])?>“. Die beiden letzten Spalten zeigen die Bestände nach der Buchung.</p>
<div class="scroll"><table class="journal"><thead><tr><th>Zeile</th><th>Datum</th><th>Buchungsart</th><th>Betrag</th><th>Ertrag<br>ausgezahlt</th><th>Kapital<br>danach</th><th>Ertrag<br>danach</th></tr></thead><tbody>
<?php foreach ($ledger as [$n,$date,$type,$amount,$share,$k,$e,$id]): ?>
<tr><td><?=$n?></td><td><?=str_replace(' ','<br>',day($date))?></td><td><?=h($types[$type])?><?php if ($id !== null): ?><br>ID <?=h($id)?><?php endif ?></td><td><?=eur($amount)?></td><td><?=eur($share)?></td><td><?=eur($k)?></td><td><?=eur($e)?></td></tr>
<?php endforeach ?>
</tbody></table></div>
</section>
<?php endif ?>
</article>
