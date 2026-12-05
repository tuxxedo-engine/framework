@ECHO OFF
CD ../
CALL php85 -d memory_limit=-1 "vendor/bin/phpstan"
CD .dev/