@echo off
title Chatbot
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0jalankan.ps1"
if errorlevel 1 pause
