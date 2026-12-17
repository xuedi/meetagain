# Linters, static analysis and accessibility checks.

# Run all tests and checks
[group('checks')]
check: checkMago checkMagoFormat checkMagoAnalyze checkMagoGuard checkPluginIsolation checkContainerDeprecations checkAudit
    {{PHP}} composer validate --strict
    {{PHP}} php bin/check-get-routes.php
    {{PHP}} php bin/check-new-parentheses.php
    echo "All tests and checks passed successfully"

# Fail on any known security advisory against the locked Composer packages or the import map
[group('checks')]
checkAudit:
    {{PHP}} composer audit --locked --no-interaction
    {{PHP}} php bin/console importmap:audit

# Check Mago (linter) - core, then each plugin against its own config
[group('checks')]
checkMago:
    {{PHP}} sh bin/mago.sh lint

# Check formatting with Mago - reports drift without writing; `just fixMago` applies it
[group('checks')]
checkMagoFormat:
    {{PHP}} sh bin/mago.sh format --dry-run

# Analyze code with Mago - core, then each plugin against its own config
[group('checks')]
checkMagoAnalyze:
    {{PHP}} sh bin/mago.sh analyze

# Check architectural rules with Mago - core, then each plugin against its own config
[group('checks')]
checkMagoGuard:
    {{PHP}} sh bin/mago.sh guard

# Run all Mago checks (lint + analyze + guard)
[group('checks')]
checkMagoAll: checkMago checkMagoFormat checkMagoAnalyze checkMagoGuard
    echo "All Mago checks complete"

# Check accessibility (Pa11y)
[group('checks')]
checkA11y url='http://meetagain.local/':
    {{DOCKER}} build pa11y -q
    {{DOCKER}} run --rm pa11y {{url}} --reporter cli --standard WCAG2AA

# Fail when compiling the dev container logs a deprecation
[group('checks')]
checkContainerDeprecations:
    {{PHP}} php bin/check-container-deprecations.php

# Compile the production container once per installed plugin, each time with one plugin removed
[group('checks')]
checkPluginIsolation:
    {{PHP}} php bin/check-plugin-isolation.php
