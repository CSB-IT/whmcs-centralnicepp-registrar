#!/usr/bin/env bash
# Builds the installable package of the module: dist/centralnicepp-VERSION.zip (with a top-level
# centralnicepp/ folder to copy to [WHMCS]/modules/registrars/) and its .sha256 file.
#
#   bin/build-release.sh VERSION [GIT-REF]     e.g. bin/build-release.sh v1.0 v1.0
#
# The files come from git (git archive of GIT-REF, default HEAD), so only committed files can end
# up in the package: never local certificates, keys or logs. Left out: tests, the OT&E smoke test,
# the vendor scoping script and vendor/metaregistrar/ (only the source of vendor-scoped/, not loaded
# at runtime).
set -euo pipefail

version=${1:?usage: bin/build-release.sh VERSION [GIT-REF]}
ref=${2:-HEAD}
root=$(cd "$(dirname "$0")/.." && pwd)
cd "$root"

include=(
    .htaccess centralnicepp.php helpers.php dnssec.tpl logo.png
    LICENSE README.md composer.json composer.lock
    lib lang docs vendor vendor-scoped
    bin/.htaccess bin/sync-contacts.php bin/generate-cert.sh
)
exclude=(':(exclude)vendor/metaregistrar')

stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT

git archive --format=tar --prefix=centralnicepp/ "$ref" -- "${include[@]}" "${exclude[@]}" | tar -x -C "$stage"

mkdir -p dist
zip_name="centralnicepp-$version.zip"
rm -f "dist/$zip_name" "dist/$zip_name.sha256"
(cd "$stage" && find centralnicepp -print | LC_ALL=C sort | zip -q -X "$root/dist/$zip_name" -@)
(cd dist && shasum -a 256 "$zip_name" > "$zip_name.sha256")

echo "dist/$zip_name ($(unzip -Z1 "dist/$zip_name" | grep -vc '/$') files)"
