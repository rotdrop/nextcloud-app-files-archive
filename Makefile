# This file is licensed under the Affero General Public License version 3 or
# later. See the COPYING file.
#
# Thin wrapper around the shared Makefile of the build-system submodule,
# only the app-specific settings live here.

SRCDIR = .
ABSSRCDIR = $(CURDIR)
DEV_LIB_DIR = $(ABSSRCDIR)/dev-scripts/lib

SHARED_VENDOR_BIN = 1
# PHPUnit stays app-local: the unit tests run on PHP < 8.4.1, too.
PHPUNIT = $(ABSSRCDIR)/vendor-bin/phpunit/vendor/bin/phpunit
APP_NOTIFICATION_API = 1
APPSTORE_FILES_EXTRA = config

include $(DEV_LIB_DIR)/makefile/app.mk

$(PHPUNIT): vendor-bin/phpunit/composer.json
	$(COMPOSER) -d vendor-bin/phpunit update --no-interaction --no-progress --prefer-dist
	touch "$@"
