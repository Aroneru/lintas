#!/bin/sh
set -e

# The settings come from the environment of this container, so they can only be
# prepared now and not while building the image.
php artisan optimize

exec "$@"
