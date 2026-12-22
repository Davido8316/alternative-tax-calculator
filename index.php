<?php
declare(strict_types=1);
require_once __DIR__.'/calculator.php';
require_once __DIR__.'/platforms.php';
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1','::ffff:127.0.0.1'],true)) {
    http_response_code(403);
    exit('Nur lokal verfügbar.');
}
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
ini_set('display_errors','0');
function h(string $s): string {return htmlspecialchars($s, ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function eur(int $x): string {return number_format($x/10000,4,',','.');}
function cents(int $x): string {return number_format($x/100,2,',','.').' €';}
function day(string $date): string {return implode('.',array_reverse(explode('-',substr($date,0,10)))).substr($date,10);}

$platformId = $_POST['platform'] ?? $_GET['platform'] ?? 'modena';
$platform = is_string($platformId) ? (PLATFORMS[$platformId] ?? null) : null;
$result = null;
$error = '';
try {
    $name = trim($_POST['name'] ?? '');
    $ref = trim($_POST['ref'] ?? '');
    $inputYear = trim($_POST['year'] ?? '');
    $free = trim($_POST['free'] ?? '0');
    $church = (int)($_POST['church'] ?? 0);
    $includeBonus = !isset($_POST['separate']);
    $withdrawFirst = isset($_POST['early']);
    $details = isset($_POST['details']);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$platform) throw new InvalidArgumentException('Bitte eine unterstützte Plattform auswählen.');
        if ($platform['timed']) $withdrawFirst = false;
        $upload = $_FILES['statement'] ?? [];
        if (($upload['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            throw new InvalidArgumentException('Bitte eine XLSX-Datei innerhalb des PHP-Uploadlimits auswählen.');
        }
        if (!preg_match('/^\d{1,4}([,.]\d{1,2})?$/D',$free) || units($free)>20000000 ||
            !in_array($church,[0,8,9],true) || ($inputYear !== '' && !preg_match('/^20\d\d$/D',$inputYear))) {
            throw new InvalidArgumentException('Bitte Steuerjahr, Kirchensteuer und verfügbaren Pauschbetrag (0 bis 2.000 €) prüfen.');
        }
        $file = $upload['tmp_name'];
        $filename = basename($upload['name']);
        $hash = hash_file('sha256',$file);
        $allowance = units($free);
        $result = calculate(readStatement($file,$platform),(int)$inputYear,$includeBonus,$withdrawFirst);
        $documentName = 'Anlage-KAP-'.$platform['filename'].'-'.$result['year'];
        [$base,$tax,$soli,$religion] = estimate($result['paid'],$allowance,$church);
    }
} catch (InvalidArgumentException $e) {
    $error = $e->getMessage();
} catch (Throwable $e) {
    $error = 'Import fehlgeschlagen. Bitte den unveränderten XLSX-Export der ausgewählten Plattform und die PHP-Module Phar, SimpleXML und BCMath prüfen.';
}
?>
<!doctype html>
<html lang="de">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=h($documentName ?? 'P2P-Steuerrechner · Alternative Besteuerung')?></title>
<style>
*{box-sizing:border-box}body{font:16px/1.5 system-ui;color:#172e40;background:#f3f6f7;margin:2em auto;padding:0 1em;max-width:1100px}
form,article{background:white;padding:clamp(1em,3vw,2em);border:1px solid #d5dfe2;border-radius:8px}
h1,h2{line-height:1.2;margin:.4em 0}h2{font-size:1.2em;margin-top:1.6em}a{color:#00615e}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:1em}
input:not([type=checkbox]),select,button{padding:.6em;border:1px solid #98acb7;border-radius:4px;font:inherit;width:100%;margin-top:.25em}
[hidden]{display:none!important}label{display:block;margin:.4em 0}button{background:#00645e;color:white;cursor:pointer;width:auto;margin-right:.5em}
.notice,[role=alert]{padding:1em;background:#fff3d8;border-left:4px solid #c48310}
.scroll{overflow:auto}table{width:100%;border-collapse:collapse;font-size:.9em;font-variant-numeric:tabular-nums}
th,td{text-align:right;border-bottom:1px solid #dce4e5;padding:.5em}th{background:#eef5f5}td:first-child,th:first-child{text-align:left}
td{white-space:nowrap}small{overflow-wrap:anywhere}tr,h2{break-inside:avoid}h2{break-after:avoid}
<?php if ($result) readfile(__DIR__.'/report.css'); ?>
</style>
<body>
<div class="controls">
<?php if ($error): ?><p role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($result): ?>
<div class="actions">
<button type="button" onclick="window.print()">Anlage drucken / als PDF speichern</button>
<button type="button" id="save">HTML herunterladen</button>
<a href="./?platform=<?=h($platformId)?>">Neue Berechnung</a>
<p>Im Druckdialog „Als PDF speichern“ wählen und die Kopf- und Fußzeilen des Browsers ausschalten. Der Ausdruck und die HTML-Datei enthalten nur die Anlage.</p>
<?php if (substr($result['last'],0,10) < $result['year'].'-12-31'): ?>
<p class="notice">Letzte Buchung im Export am <?=day(substr($result['last'],0,10))?>. Vor der Abgabe die Vollständigkeit bis 31.12.<?=$result['year']?> und die Bankeingänge abgleichen.</p>
<?php endif ?>
<details>
<summary>Persönliche Steuerschätzung · <?=cents($tax+$soli+$religion)?> · nur in dieser Ansicht</summary>
<p><?=eur($result['paid'])?> € ausgezahlter Ertrag abzüglich <?=eur($result['paid']-$base)?> € genutztem Sparer-Pauschbetrag (verfügbar <?=eur($allowance)?> €) ergibt <?=eur($base)?> € Bemessungsgrundlage.</p>
<table><tbody>
<tr><td>Einkommensteuer auf Kapitalerträge · Basis ÷ (4 + <?=$church?>/100)</td><td><?=cents($tax)?></td></tr>
<tr><td>Solidaritätszuschlag · 5,5 % der Einkommensteuer</td><td><?=cents($soli)?></td></tr>
<tr><td>Kirchensteuer · <?=$church?> % der Einkommensteuer</td><td><?=cents($religion)?></td></tr>
<tr><th>Geschätzte Gesamtbelastung</th><th><?=cents($tax+$soli+$religion)?></th></tr>
</tbody></table>
<p>Die Zuschläge beruhen auf der ungerundeten Steuer. Centbruchteile beim Solidaritätszuschlag entfallen. Weitere Einkünfte, Verlustverrechnung, Quellensteuer, bereits abgeführte Steuer und Günstigerprüfung bleiben außer Ansatz.</p>
</details>
</div>
<script>
document.querySelector('#save').onclick = () => {
    const doc = document.documentElement.cloneNode(true);
    doc.querySelector('.controls').remove();
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob(['<!doctype html>',doc.outerHTML],{type:'text/html;charset=utf-8'}));
    link.download = <?=json_encode($documentName.'.html')?>;
    link.click();
    setTimeout(()=>URL.revokeObjectURL(link.href),30000);
};
</script>
<?php else: ?>
<form method="post" enctype="multipart/form-data">
<h1>P2P-Steuerrechner</h1>
<p>Alternative Besteuerung für private Anlagen in Deutschland. Die Verarbeitung erfolgt lokal ohne Datenbank.</p>
<label>Plattform
<select name="platform" id="platform" required>
<?php foreach (PLATFORMS as $key => $p): ?>
<option value="<?=h($key)?>" data-timed="<?= (int)$p['timed']?>" data-bonus="<?=h($p['types']['bonus'] ?? '')?>" data-export="<?=h($p['export'])?>" data-sheet="<?=h($p['sheet'])?>" <?=$key===$platformId?'selected':''?>><?=h($p['name'])?></option>
<?php endforeach ?>
</select></label>
<p>Lade den vollständigen Export in EUR seit Kontoeröffnung hoch. <span id="format"></span></p>
<label>Originaldatei (.xlsx, maximal <?=h(ini_get('upload_max_filesize'))?>)
<input required type="file" name="statement" accept=".xlsx"></label>
<div class="grid">
<label>Steuerjahr<input name="year" type="number" min="2000" max="2099" placeholder="Letztes Buchungsjahr" value="<?=h($inputYear)?>"></label>
<label>Name (optional)<input name="name" maxlength="100" value="<?=h($name)?>"></label>
<label>Steuernummer (optional)<input name="ref" maxlength="50" value="<?=h($ref)?>"></label>
</div>
<h2>Persönliche Steuerschätzung</h2>
<p>Diese Angaben und die geschätzte Steuer erscheinen nur im Rechner. Die Anlage weist die Kapitalerträge vor dem Sparer-Pauschbetrag aus.</p>
<div class="grid">
<label>Noch verfügbarer Sparer-Pauschbetrag (€)<input name="free" inputmode="decimal" required value="<?=h($free)?>"></label>
<label>Kirchensteuer<select name="church"><?php foreach ([0,8,9] as $k): ?><option value="<?=$k?>" <?=$church===$k?'selected':''?>><?=$k?> %</option><?php endforeach ?></select></label>
</div>
<small>Nur den nach anderen Kapitalerträgen verbleibenden Betrag eintragen. 0 € bedeutet vollständig ausgeschöpft.</small>
<h2>Buchungsreihenfolge und Anhang</h2>
<label><input name="separate" type="checkbox" <?=$includeBonus?'':'checked'?>> <span id="bonus">Boni</span> separat ausweisen und wie Kapital fortführen. Standardmäßig zählen Boni als Ertrag.</label>
<label><input name="early" type="checkbox" <?=$withdrawFirst?'checked':''?>> Auszahlungen vor allen Gutschriften desselben Tages verarbeiten (Standard ist danach).</label>
<label><input name="details" type="checkbox" <?=$details?'checked':''?>> Vollständiges Buchungsjournal einschließlich Vorjahren anhängen.</label>
<p class="notice">Die alternative Methode setzt den Zufluss bei Auszahlung auf das Girokonto an. Die steuerliche Anerkennung hängt vom Einzelfall ab. Gleiche die Auszahlungen mit deinen Bankgutschriften ab. <span id="order"></span></p>
<button>Bericht berechnen</button>
</form>
<script>
const selector = document.querySelector('#platform');
function updatePlatform() {
    const data = selector.selectedOptions[0].dataset;
    const timed = data.timed === '1';
    document.querySelector('#format').textContent = data.export + ' · Blatt „' + data.sheet + '“';
    document.querySelector('#bonus').textContent = data.bonus;
    document.querySelector('#order').textContent = timed
        ? 'Die Reihenfolge richtet sich nach Zeitstempel und Transaktions-ID.'
        : 'Der Export enthält keine Uhrzeiten.';
    for (const [field, hide] of [['early', timed], ['separate', !data.bonus]]) {
        const input = document.querySelector('[name="'+field+'"]');
        input.disabled = hide;
        input.closest('label').hidden = hide;
    }
}
selector.addEventListener('change', updatePlatform);
window.addEventListener('pageshow', updatePlatform);
updatePlatform();
</script>
<?php endif ?>
</div>
<?php if ($result) require __DIR__.'/report.php'; ?>
</body></html>
