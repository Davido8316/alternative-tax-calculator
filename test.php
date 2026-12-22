<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/calculator.php';
require __DIR__.'/platforms.php';
function check(bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException($test);
    echo "OK $test\n";
}
$rows = [
    ['2026-02-01','withdrawal',-units('55'),2],
    ['2026-01-01','withdrawal',-units('55'),3],
    ['2026-01-01','interest',units('10'),4],
    ['2025-12-31','deposit',units('100'),5]
];
$r = calculate($rows,2026,true,false);
check($r['opening'] === [1000000,0] && $r['payments'][0][6]===50000,'Vortrag und Teilauszahlung');
check($r['paid']===100000 && $r['income']===0 && $r['capital']===0,'Komplettauszahlung');
check(calculate($rows,2026,true,true)['payments'][0][6]===0,'Tagesreihenfolge');
check(calculate($rows,2025,true,false)['capital']===1000000,'Jahresgrenze');
check(estimate(1000000,0,0)===[1000000,2500,137,0],'Steuer und Soli');
check(estimate(4090000,0,9)===[4090000,10000,550,900],'Kirchensteuer');
check(estimate(100,100,8)===[0,0,0,0],'Pauschbetrag');
try {
    calculate([$rows[0]],2026,true,false);
    throw new RuntimeException('Überziehung akzeptiert');
} catch (InvalidArgumentException $e) {check(true,'Überziehung abgewiesen');}
$sample = [
    ['2026-01-02 12:00:00','withdrawal',-1080000,2,'6'],
    ['2026-01-02 11:00:00','correction',-20000,3,'5'],
    ['2026-01-02 11:00:00','repayment',1000000,4,'4'],
    ['2026-01-02 09:00:00','interest',100000,5,'3'],
    ['2026-01-01 09:00:00','investment',-1000000,6,'2'],
    ['2026-01-01 09:00:00','deposit',1000000,7,'1'],
];
$r = calculate($sample,2026,true,false);
check($r['paid']===80000 && $r['invested']===0 && count($r['payments'])===1,'Interne Umbuchungen und Zinskorrektur');
check(array_column($r['ledger'],7)===['1','2','3','4','5','6'],'Zeitstempel und Transaktions-ID');
$example = ['Transaction ID'=>'1','Currency'=>'EUR','Amount'=>'1','Type'=>'deposit','Timestamp'=>'2026-01-02 12:00:00'];
foreach (['Currency'=>'USD','Type'=>'unmapped','Timestamp'=>'2026-02-30 12:00:00','Amount'=>'-1'] as $field=>$bad) {
    try {
        normalizeBooking([$field=>$bad]+$example,PLATFORMS['ffforest'],2);
        throw new RuntimeException("Fehler in $field wurde übersehen");
    } catch (InvalidArgumentException $e) {check(true,"Fehler in $field erkannt");}
}

// Optional CLI arguments: paths to the original Modena and FF Forest statements.
foreach (['modena','ffforest'] as $i=>$key) {
    if (!isset($argv[$i+1])) continue;
    $data = readStatement($argv[$i+1],PLATFORMS[$key]);
    foreach ([true,false] as $bonus) {
        $r = calculate($data,0,$bonus,false);
        $cash = array_sum(array_column($data,2));
        check($cash+$r['invested']===$r['capital']+$r['income'],"$key Kontrollsumme");
        $earnings = $r['totals']['interest']+$r['totals']['correction']+($bonus?$r['totals']['bonus']:0);
        check($r['opening'][1]+$earnings===$r['paid']+$r['income'],"$key Ertragsabgleich");
    }
}
