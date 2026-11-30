# Changelog

All notable changes to `thirdline/reporting`.

## [Unreleased]

### Changed

- `pdf()` stamps "Page X of Y" at the foot of every page after the first. The
  position assumes a 16mm side margin and an empty right-hand end to the footer
  band; a consumer whose layout prints its own page numbers must drop them.
  Replaces CSS `counter(pages)`, which dompdf prints as 0.

## [0.1.0] - 2026-09-06

Initial extraction, migration Phase 7.1c. `DocumentRenderer` moved with
`git mv`, so `git log --follow` reaches the original history.

### Added

- `DocumentRenderer` — PDF, XLSX and CSV output.
- `Contracts\ResolvesDocumentBranding`, so the renderer can be told whose
  document it is without knowing what an organisation is.
- `ReportingServiceProvider`.

### Changed

- `branding()` no longer builds branding from an `Organization`. It delegates
  to the bound resolver and returns an empty array when none is bound — the
  five product-specific columns it used to read, one of them a Nigerian banking
  regulator code, moved to the consuming application.
