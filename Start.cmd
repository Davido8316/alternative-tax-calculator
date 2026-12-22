@echo off
cd /d "%~dp0"
echo P2P-Steuerrechner - zum Beenden dieses Fenster schliessen.
start "" /b powershell.exe -NoProfile -Command "Start-Sleep -Seconds 1; Start-Process 'http://127.0.0.1:8139/'"
"C:\xampp\php\php.exe" -S 127.0.0.1:8139 index.php
pause
