# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](http://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- configurable "on conflict" policy for the extraction target folder:
  `fail` (default), `rename`, or `merge` into the existing folder - merging
  keeps the files which are not part of the archive and overwrites same-named
  members, like Nextcloud does when a folder is uploaded over an existing one

### Fixed

- extraction to object-store targets (e.g. S3-compatible external storage):
  copy archive members through `IStorage::fopen()` and verify the written size
  instead of relying on `IStorage::copyFromStorage()`, whose stream fallback
  aborted silently on members above the backend's single-part PUT limit
  (100 MiB for the S3 backends) and still reported the extraction as a success

## [1.3.2] -- 2026-11-17

### Added

- notify users when a mount point is removed because the archive file is gone

### Fixed

- normalize stored archive mount-point paths
- resolve shared archives lazily during mount assembly
- prevent SIGPIPE from causing false failures in CI smoke-test assertions

### Changed

- identify CI archives by app version and checkout SHA, with explicit build
  provenance and upgrade-baseline information
- limit CI install and update tests to supported Nextcloud versions 33-35

## [1.3.1] -- 2026-10-01

### Fixed

- typo in ExceptionMiddleware leading to an exception
- broken migrations making it impossible to freshly install this app

## [1.3.0] -- 2026-09-29

### Changed

- support NC33-NC35 and up
- drop support for NC32 and below
- support PHP 8.4 and up
- drop support for PHP 8.3 and below
- switch to Vue3

### Added

- basic CI checks for PRs (courtesy Fabio Fantoni)
- "extract here" menu item (courtesy Fabio Fantoni)
- tarball generation on tag vX.Y.Z push (courtesy Fabio Fantoni)

### Fixed

- replace legacy storage ids using the archive pathname by consistent
  storage ids using the archive file id
- remove the storage file path name from the database cache
- wrap wapmorgan\UnifiedArchive using php-scoper
- improved filename encoding handling (courtesy Fabio Fantoni)

## [1.2.8] -- 2025-10-15

### Added

- claim to support NC32, drop NC29.

### Fixed

- workaround issues in Nextcloud core which notoriously copies also
  the permissions out of read-only storage to the destination of a
  copy operation. See https://github.com/rotdrop/nextcloud-app-files-archive/issues/55.
- translations courtesy of the Nextcloud language team

## [1.2.7] -- 2025-06-22

### Added

- optionally make mounting the archive the default action when
  clicking on the file, this means:
  - the action will still be visible in the action/context
    menu, but just like clicking on a folder will navigate to that
    folder, clicking on the archive file will now first mount it and
    then navigate to the mount point, i.e. open the mounted directory tree
  - if an archive is already mounted, then clicking on the archive (if
    configured) will still display a notice that this is the case and
    the also will navigate to the mounted archive folder.
  - if asynchronous mounting is the default then a simple click will
    still initiate the mount background job, but that's it in this case.

### Fixed

- WIP: composer dependencies with NC29

- some of the personal settings tried to access admin settings which
  luckily did not work. Fix this and store all values in the personal
  settings of the respective user.

## [1.2.6] -- 2025-04-09

### Fixed

- node busy indicator handling for frontend operations

## [1.2.5] -- 2025-04-08

### Added

- support Nextcloud 29 / 30 / 31

### Removed

- drop support fro Nextcloud 28 and older

### Changed

- convert to Vue Composition API and Typescript

### Remarks

Starting with NC31 the (unfortunately unofficial) interface for
defining storages has changed. Starting from NC v31 the underlying
abstract base class is strongly type-hinted. Before v31 it was
"sloppy". This introduces a code bifurcation in lib/Storage which
hopefully can be abandoned when NC V29 and v30 are obsoleted,
i.e. when Nextcloud v33 is released.

## [1.2.4-rc7] - 2024-05-29

### Fixed

- stripping of common directory prefixes was deeply broken

- fix issue #38 "Unable to copy folders to another folder"

- fix setting the archive-bomb limits in the settinhs pages

- fix non-utf-8 external apps by setting environment variables

- fix mime-type and aliases registration

- work around AlchemyZippy bug in UnifiedArchive

- fix construction of zip-bomp protection exception

- pome quirks, unicode normalization

### Added

- support NC 29

- include symfony console to make vendor/bin/cam (UnifiedArchive command line utility) functional

## [1.2.3] - 2024-03-30

### Fixed

- A spurious error message in the logs. This did not affect the
  functi
  onality of the app but puzzled its users.

## [1.2.2] - 2024-03-23

### Fixed

- restore PHP 8.1 compatibility

- personal settings dialog courtesy of @kemitix

## [1.2.1] - 2024-03-21

### Fixed

- Database migration

- Some trait classes use constants, so we need PHP >= 8.2

## [1.2.0] - 2024-03-17

### Added

- Support Nextcloud v28, in particular use the new event-bus as the
  old legacy file-list is no longer available.

### Changed

- Reduce the size of the JS assets needed to hook in to the files-app sidebar

- Use latest @nextcloud/vue toolkit.

- Drop support for Nextcloud <= v27. The differences in the files-API
  are just too big.

- Translations

### Fixed

- Fix the use of the file-cache in order to avoid excessive re-scans
  of the potentionally large and complicated archive file.

## [1.1.4-rc1] - unreleased

#### Fixed

- update some packages

## [1.1.3] - 2023-08-02

### Fixed

- Update Vue components
- Update archive backend
- translations and spelling
- fix handling of password protected archives

## [1.1.2] - 2023-01-19

### Fixes

- Bump the minimal required PHP version to 8.0 as the app breaks installations still using PHP 7.4.

## [1.1.1] - 2023-01-17

### Fixed

- Theming and styles for Nextcloud v25

## [1.1.0] - 2022-12-11

### Added

- background jobs

### Fixed

- a bunch of orthographical errors with respect to the untranslated (en_US) texts

## [1.0.6] - 2022-11-17

### Added

- internal restructuring of Vue and PHP source code, there is now a
  common base of code shared between the
  [PDF Downloader](https://github.com/rotdrop/nextcloud-app-pdf-downloader)
  and this app.

## Fixed

- fix mime-type injection code

## [1.0.5] - 2022-11-12

### Fixed

- app category is now "files", no longer "office"

## [1.0.4] - 2022-11-12

### Fixed

- Nextcloud is missing some prominent MIME-type mappings. Add them.
- Performance for large archives -- partly. This is still an issue,
  but has been improved
- Correctness of file-listing if underlying archive file has changed.

### Added

- expose the back-end driver name in the side-bar menu to ease debugging

## [1.0.3] - 2022-11-10

### Fixed

- File-cache inconsistency causing mount-points not showing up in UI
- Avoid using NelexaZip as archive-backend for ZIP-archives as it
  causes problems at least with archives generated by the `zipper`
  app.

### Added

- Optionally strip a common path prefix when mounting or extracting
  archives. This is meant for the not unsual case when the archive
  content is wrapped into a top-level directory.
- templates for the mount/extraction folder names via user preferences
- conflict resolution if the target mount point / extraction folder
  already exists

## [1.0.2] - 2022-11-09

### Fixed

- screenshot links in appinfo.xml

## [1.0.1] - 2022-11-09

### Added

- Encryption support

## [1.0.0] - 2022-11-07

### Added

- First un-release
