# Changelog

## 1.8.0 — Unreleased

### Fixed
- No more `curl_close()` deprecation notice on PHP 8.5. The call is skipped on PHP 8.0+, where it has no effect.
- When the API responds with a non-JSON body (an HTTP 5xx error page, for example), `error` now contains the HTTP status and the beginning of the body instead of an empty `"cURL Error: "`.

### Added
- Test suite (`tests/run.php`) that runs against a local stub of the API on PHP 5.5 – 8.5, and GitHub Actions CI.
- `composer.json` declares the supported PHP versions (`>=5.5`).

### Unchanged
- Public API: `new Kraken($key, $secret, $timeout, $proxyParams)`, `url()`, `upload()`, `status()` and their return values.
