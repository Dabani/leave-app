#!/bin/bash
# usage: bash scripts/upgrade-laravel.sh <12|13>
# Run on a branch. Stops at the first failure.
# Why two steps: "composer require ... --with-all-dependencies" leaves the app's other dev packages locked,
# which can conflict with the new framework. So: change the constraints only, then update everything.
# Constraints are written as "13.*" (not "^13.0") because Windows cmd and .bat wrappers can swallow "^",
# leaving an exact "13.0" pin that Composer blocks for security advisories.
set -e
V="$1"
case "$V" in
  12) PHPUNIT=11; PEST=3 ;;
  13) PHPUNIT=12; PEST=4 ;;
  *)  echo "usage: $0 <12|13>"; exit 1 ;;
esac
php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' || { echo "PHP 8.3+ required"; exit 1; }

# bump <package> <major>: change the constraint only if the app already requires the package
has() { php -r '$j = json_decode(file_get_contents("composer.json"), true); exit(isset($j[$argv[1]][$argv[2]]) ? 0 : 1);' "$1" "$2"; }
bump() {
  if has require "$1"; then composer require "$1:$2.*" --no-update
  elif has require-dev "$1"; then composer require --dev "$1:$2.*" --no-update
  fi
}

php artisan test

bump laravel/framework "$V"
bump phpunit/phpunit "$PHPUNIT"
bump pestphp/pest "$PEST"
bump pestphp/pest-plugin-laravel "$PEST"
if [ "$V" = "13" ]; then
  bump laravel/tinker 3
  bump laravel/boost 2
fi

composer update --with-all-dependencies
php artisan optimize:clear
php artisan test
echo "Laravel ${V} OK. Review https://laravel.com/docs/${V}.x/upgrade, then commit."
