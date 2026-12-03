#!/bin/sh
# Builds the WaterdogPE companion plugin against the WaterdogPE jar you run.
# Usage: proxy/waterdogpe/build.sh /path/to/waterdog.jar [output.jar]
# Copy the output into WaterdogPE's plugins folder and restart the proxy.
set -eu
dir=$(cd "$(dirname "$0")" && pwd)
waterdog=${1:?Usage: build.sh /path/to/waterdog.jar [output.jar]}
out=${2:-$dir/build/CustomiesProxy.jar}
classes=$(mktemp -d)
trap 'rm -rf "$classes"' EXIT
javac --release 17 -proc:none -Xlint:all -Werror -cp "$waterdog" -d "$classes" $(find "$dir/src" -name '*.java')
cp "$dir/waterdog.yml" "$classes/"
mkdir -p "$(dirname "$out")"
jar --create --file "$out" -C "$classes" .
echo "$out"
