#!/bin/sh
set -eu

extension=$1
# Pin the upstream builds that support PHP 8.6 until stable releases land.
case "$extension" in
    pcov)
        source=https://codeload.github.com/krakjoe/pcov/tar.gz/3795c08561d69ca7f55f693492de59a65a6a182d
        checksum=29e9a0ef0e717305c98aac05b1530dba2c3f05caf7ecdd3f9db50faf51ef1073
        ;;
    xdebug)
        source=https://codeload.github.com/xdebug/xdebug/tar.gz/refs/tags/3.6.0alpha1
        checksum=e4f1ad4de249cb1f64173bbace2ae6d5974537053830a6b16e0f1f19c6fa2f3c
        ;;
    *)
        echo "Unsupported development extension: $extension" >&2
        exit 1
        ;;
esac

cd /tmp/php-extension
mkdir "$extension"
cd "$extension"
curl --fail --silent --show-error --location --output source.tar.gz "$source"
printf '%s  source.tar.gz\n' "$checksum" | sha256sum -c -
tar -xzf source.tar.gz --strip-components=1
phpize
./configure
make -j"$(nproc)"
make install
docker-php-ext-enable "$extension"
