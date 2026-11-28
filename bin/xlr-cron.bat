@echo off
rem ---------------------------------------------------------------------------------------------------------------
rem  Housekeeping job of XLRstats for the Windows Task Scheduler (see INSTALL.md, section 5).
rem  Writes its output to logs\cron.log.   Usage:   xlr-cron.bat C:\xampp\php\php.exe
rem  Without an argument it uses the variable XLR_PHP, or "php" from the PATH.
rem ---------------------------------------------------------------------------------------------------------------
setlocal
set "APP=%~dp0.."
set "PHP_EXE=%~1"
if "%PHP_EXE%"=="" set "PHP_EXE=%XLR_PHP%"
if "%PHP_EXE%"=="" set "PHP_EXE=php"
"%PHP_EXE%" "%APP%\bin\cake.php" cron >> "%APP%\logs\cron.log" 2>&1
exit /b %ERRORLEVEL%
