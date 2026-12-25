@echo off
title Atur ulang sandi Chatbot
cd /d "%~dp0"
"%USERPROFILE%\.config\herd\bin\php84\php.exe" artisan account:reset
pause
