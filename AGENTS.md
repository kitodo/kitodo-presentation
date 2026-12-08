# AGENTS.md

Guidance for AI coding agents working in this repository. It lists only what
cannot easily be derived from the code. Add an entry when an agent is seen to
get something wrong; do not add summaries of the code base.

## Where to look

- Supported PHP and TYPO3 versions, and all Composer scripts: `composer.json`.
- Installing dependencies, running tests, building the documentation, static
  analysis: `DEVELOPMENT.md`. Options of the test runner:
  `Build/Test/runTests.sh -h`.
- Branches which still get fixes: `SUPPORTED_VERSIONS.md`.
- Architecture and metadata handling: `Documentation/Developers/`.

## Coding guidelines

Read and follow the binding
[Kitodo Coding Guidelines](https://github.com/kitodo/coding-guidelines)
(German) and the TYPO3 Coding Guidelines which they reference before making
any change.

## Pitfalls

- Unit tests need only PHP (`composer test:unit:local`). Functional tests
  need services as well: MariaDB or MySQL, Solr with the configsets from
  `Configuration/ApacheSolr/configsets` and the OCR highlighting plugin, and
  two PHP web servers reachable as `web:8000` and `web:8001`.
  `composer test:func` starts all of them in containers with
  `docker compose` (Podman works too, if it provides that command). Without
  containers, provide the same services yourself; the settings to copy are
  in `Build/Test/docker-compose.yml` (`typo3Database*` environment
  variables) and `Build/Test/test.env` (Solr host).
- A single test file is passed as the last argument, extra PHPUnit options
  with `-e`:
  `Build/Test/runTests.sh -s functional -e "--filter canGetLogicalStructure" Tests/Functional/Common/MetsDocumentTest.php`
- `composer phpstan` always uses `.github/phpstan_13.4.neon`. After installing
  against TYPO3 12.4, run
  `vendor/bin/phpstan --configuration=.github/phpstan_12.4.neon` instead.
- `Kitodo\Dlf\Common\AbstractDocument` (the parsed METS or IIIF document) is
  not the Extbase entity `Kitodo\Dlf\Domain\Model\Document` (the database
  row). The entity carries the parsed document in `getCurrentDocument()`.
- Parsed documents are serialized into the `tx_dlf_doc` cache. When adding a
  property to a document class, update `__sleep()` and `__wakeup()` in both
  `MetsDocument` and `IiifManifest`.
- Tests must not fetch documents from the internet. Inside the test
  containers `http://web:8001` serves the repository root; snapshots of
  remote documents are kept in `Tests/Fixtures/Remote/` (see the README
  there).
- `Resources/Public/JavaScript/DlfMediaPlayer/` and the matching CSS are
  built by webpack from `Resources/Private/`. Never edit the built files.
  All npm commands run from `Build/`.

## Commits and pull requests

- One task per branch and pull request, created from `main`. No unrelated
  cosmetic changes.
- Changed or new behaviour needs a unit or functional test; a bug fix needs a
  regression test.
- Commit subjects start with `[BUGFIX]`, `[FEATURE]`, `[MAINTENANCE]`,
  `[SECURITY]` or `[DOCUMENTATION]`.
- Commits are signed off (`git commit -s`). Work materially shaped by an AI
  tool also carries an `Assisted-by` trailer before the sign-off, and no
  `Co-Authored-By` for the tool:

  ```
  Assisted-by: <ModelName> <Version> (<Vendor>)
  Signed-off-by: Jane Doe <jane@example.org>
  ```

- A pull request description, comment or review reply written by an AI
  assistant says so in its first line and names the model, for example:
  `*This comment was written by <ModelName> <Version> (<Vendor>) on behalf of Jane Doe.*`
  The human author stays responsible for the contribution.
