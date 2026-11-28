@echo off
rem ---------------------------------------------------------------------------------------------------------------
rem  Console of XLRstats on Windows, for example:   bin\cake cron      bin\cake images status
rem  Uses "php" from the PATH. To use another PHP, set XLR_PHP first:   set XLR_PHP=C:\xampp\php\php.exe
rem ---------------------------------------------------------------------------------------------------------------
setlocal
if "%XLR_PHP%"=="" (set "PHP_EXE=php") else (set "PHP_EXE=%XLR_PHP%")
"%PHP_EXE%" "%~dp0cake.php" %*
exit /b %ERRORLEVEL%
