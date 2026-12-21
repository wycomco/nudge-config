# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Added major version 27 (macOS 27 Golden Gate) with minor versions 27.0 to 27.3
- Added update info for macOS minor versions up to 26.7.4, 15.8.4 and 14.8.9 (released 2026-02-11 to 2026-12-14)
- Added hardware models: MacBook Air (13-inch and 15-inch, M5), MacBook Neo, MacBook Pro (14-inch and 16-inch, M5 Pro or M5 Max), MacBook Pro (14-inch and 16-inch, PROLED XDR), MacBook Pro (14-inch, M6), iMac (24-inch, M6, 2026), Mac mini (M5 Pro), Mac mini (M6), Mac Studio (M5 Max or M5 Ultra)

### Changed

- macOS 26 is the last supported major version for the Intel models iMac (Retina 5K, 27-inch, 2020), MacBook Pro (16-inch, 2019), MacBook Pro (13-inch, 2020, Four Thunderbolt 3 ports) and Mac Pro (2019), which macOS 27 no longer supports

### Fixed

- The JSON endpoint no longer fails with an error 500 when the newest (or maximum) major version has no release older than the configuration's deferral days yet, e.g. right after a new major version was added. It falls back to the newest qualifying release of an older major version (404 if there is none at all)

## [0.3.5] - 2026-01-29

### Added

- Added hardware model MacBook Pro (14-inch, M5, Oct 2025)
- Added update info for recent macOS minor versions 14, 15 and 26


## [0.3.4] - 2025-09-17

### Added

- Second model identifier for Mac Studio (2025)
- Added major version 26
- Added update info for recent macOS  minor versions 14, 15 and 26


## [0.3.3] - 2025-09-05

### Fixed

- Fixed max OS for MacBook Air (Retina, 13-inch, 2018) and MacBook Air (Retina, 13-inch, 2019)

## [0.3.2] - 2025-06-23

## Added

- Added major version 15
- Added update info for recent macOS minor versions 15, 14 and 13
- Added new devices

## Changed

- Major versions for devices not capable of macOS 26

### Fixed

- Fixed max OS for MacBook (Retina, 12-inch, 2017)

## [0.3.1] - 2024-05-14

## Added

- Added update info for macOS 14.5, 13.6.7, and 12.7.5

## Changed

- Updated dependecies

## [0.3.0] - 2024-04-17

### Changed

- Enhanced the README with some more information and screenshots

## [0.2.0] - 2024-04-03

### Added

- Added a database seeder to update hardware models and operating system versions after an app update

### Changed

- Adjusted the displayed meta data for minor operating system versions
- Set the alignment of icon columns to center
- Explicitly set a date format (Y-m-d) for the release dates

### Fixed

- Prevent null values for acceptableApplicationBundleIDs and blockedApplicationBundleIDs, what has led to an error in Nudge
- Set correct attribute name for blockedApplicationBundleIDs

## [0.1.1] - 2024-03-27

### Added

- Added previously missing 13.6.3 and 13.6.4 to database seeder

## [0.1.0] - 2024-03-26

### Added

- Added a CHANGELOG to document notable changes
- Allow the definition of days before a new update gets enforced
