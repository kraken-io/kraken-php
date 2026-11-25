# Run the 1.x test suite in Docker, no local PHP needed.
#   make test            # PHP 8.4 (default)
#   make test PHP=5.6
#   make test-all        # every tested version

PHP ?= 8.4
SUPPORTED ?= 5.5 5.6 7.0 7.1 7.2 7.3 7.4 8.0 8.1 8.2 8.3 8.4 8.5

.PHONY: test test-all

test:
	docker run --rm -v "$(CURDIR)":/app -w /app php:$(PHP)-cli php tests/run.php

test-all:
	@set -e; for v in $(SUPPORTED); do $(MAKE) --no-print-directory test PHP=$$v; done
