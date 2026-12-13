@echo off
setlocal
cd /d "%~dp0"
set "PHP=php"
if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
"%PHP%" -v >nul
if errorlevel 1 (
 echo PHP or XAMPP is required.
 pause
 exit /b 1
)
start "" "http://127.0.0.1:8129/index.php"
"%PHP%" -S 127.0.0.1:8129 -t .
if errorlevel 1 pause
