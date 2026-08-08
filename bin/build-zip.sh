#!/usr/bin/env bash
set -euo pipefail

repository_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
plugin_source="${repository_root}"
plugin_file="${plugin_source}/ask-first-analytics.php"
artifact_dir="${repository_root}/artifacts"

if [[ ! -f "${plugin_file}" ]]; then
  echo "Ask First Analytics plugin source was not found." >&2
  exit 1
fi

version="$(
  sed -n 's/^ \* Version:[[:space:]]*//p' "${plugin_file}" |
    head -n 1 |
    tr -d '[:space:]'
)"

if [[ ! "${version}" =~ ^[0-9]+\.[0-9]+\.[0-9]+([.-][A-Za-z0-9.-]+)?$ ]]; then
  echo "Could not read a semantic plugin version from ${plugin_file}." >&2
  exit 1
fi

build_root="$(mktemp -d "${TMPDIR:-/tmp}/ask-first-analytics-build.XXXXXX")"
trap 'rm -rf "${build_root}"' EXIT

package_root="${build_root}/ask-first-analytics"
mkdir -p "${package_root}/assets" "${package_root}/includes" "${artifact_dir}"

cp -p "${plugin_source}/ask-first-analytics.php" "${package_root}/"
cp -p "${plugin_source}/uninstall.php" "${package_root}/"
cp -p "${plugin_source}/readme.md" "${package_root}/"
cp -p "${plugin_source}/readme.txt" "${package_root}/"
cp -p "${plugin_source}/LICENSE" "${package_root}/"
cp -p "${plugin_source}/assets/consent.js" "${package_root}/assets/"
cp -p "${plugin_source}/assets/consent.css" "${package_root}/assets/"
cp -p "${plugin_source}/assets/admin.js" "${package_root}/assets/"
cp -p "${plugin_source}/assets/admin.css" "${package_root}/assets/"
cp -p "${plugin_source}/assets/block.js" "${package_root}/assets/"
cp -p "${plugin_source}"/includes/*.php "${package_root}/includes/"
cp -Rp "${plugin_source}/lib" "${package_root}/lib"

artifact="${artifact_dir}/ask-first-analytics-${version}.zip"
(
  cd "${build_root}"
  find ask-first-analytics -type f -print |
    LC_ALL=C sort |
    zip -q -X "${artifact}" -@
)

checksum="${artifact}.sha256"
(
  cd "${artifact_dir}"
  shasum -a 256 "$(basename "${artifact}")" > "$(basename "${checksum}")"
)

echo "${artifact}"
echo "${checksum}"
