# Roadmap

Planned work on Import & Export (`t3import_export`) after 4.0.0 (state
2026-12-01). Each item is done in its own pull request. Versions and order
may change. Breaking changes and deprecations are described in
[Deprecations](Documentation/DEPRECATIONS.rst).

Several items depend on the core library
[cpsit/import-export-core](https://github.com/CPS-IT/import-export-core); see
its [roadmap](https://github.com/CPS-IT/import-export-core/blob/main/ROADMAP.md).

## Support branches

`support/typo3-v13` (3.x), `support/typo3-v12` (2.x) and `support/typo3-v11`
(1.x) get bug fixes only (including security fixes). See the support matrix in
[README.md](README.md#support-matrix).

## 4.1.0: component identifiers

Tasks can reference components by a short identifier, e.g.
`processor.set-values@1`, as well as by class name. Fully qualified class
names stay supported, so projects can keep using their own components.
Requires core 0.8.0.

| Issue | Item | Depends on |
|-------|------|------------|
| [#229](https://github.com/dwenzel/t3import_export/issues/229) | Register the components of the core and of the extension by identifier | core [#132](https://github.com/CPS-IT/import-export-core/issues/132), [#133](https://github.com/CPS-IT/import-export-core/issues/133) |
| [#230](https://github.com/dwenzel/t3import_export/issues/230) | Components of other extensions: attribute, DI tag, duplicate detection, setting `allowClassNames` | #229 |
| [#231](https://github.com/dwenzel/t3import_export/issues/231) | Identifiers in examples and documentation; command to list the components | #229 |
| [#232](https://github.com/dwenzel/t3import_export/issues/232) | Optional: schemas for the extension's components, command to check a configuration | #229, core [#134](https://github.com/CPS-IT/import-export-core/issues/134) |

Bug fixes and small changes, independent of the identifiers:

| Issue | Item |
|-------|------|
| [#222](https://github.com/dwenzel/t3import_export/issues/222) | `DataSourceDynamicRepository`: constraint `in` fails with a TypeError |
| [#224](https://github.com/dwenzel/t3import_export/issues/224) | `NotEmptyValidator` throws for a missing path |
| [#226](https://github.com/dwenzel/t3import_export/issues/226) | `ArrayToXMLStream` fails for integer and float values |
| [#228](https://github.com/dwenzel/t3import_export/issues/228) | `PropertyMappingConfigurationBuilder` configures one child more than `maxItems` |
| [#239](https://github.com/dwenzel/t3import_export/issues/239) | `RecreateSlug`: option `siteId` is read but not used |
| [#240](https://github.com/dwenzel/t3import_export/issues/240) | `ArrayToXMLStream`: unused injections |
| [#241](https://github.com/dwenzel/t3import_export/issues/241) | `DataTargetFileStream`: inheritance from `DataTargetRepository`, fixed temporary directory |
| [#242](https://github.com/dwenzel/t3import_export/issues/242) | `SetL10nParent`: implicit restrictions and fixed field names |
| [#243](https://github.com/dwenzel/t3import_export/issues/243) | `InsertMultiple`: errors are swallowed (values with commas come with #234 in 4.2.0) |

## 4.x: components moved to the core

4.2.0, 4.3.0 (core ^0.9), 4.4.0 (core ^0.10), 4.5.0 (core ^0.11, #235) and 4.6.0 (core ^0.12, #290) are released. Components that need no TYPO3 move into the core
(core issues #137 to #140). The lookup of core #139 is released with core
0.9.0 and 0.11.0. The
extension keeps deprecated adapters, adds the TYPO3-specific parts (FAL, TYPO3
database connections) and removes the adapters in 5.0.

| Issue | Item | Depends on |
|-------|------|------------|
| [#233](https://github.com/dwenzel/t3import_export/issues/233) | Adapters for `ArrayToXMLStream`, `DataTargetFileStream`, `DataTargetXMLStream` | core [#137](https://github.com/CPS-IT/import-export-core/issues/137) |
| [#234](https://github.com/dwenzel/t3import_export/issues/234) | Initializers as adapters on the core initializers; SQL `where` deprecated | core [#138](https://github.com/CPS-IT/import-export-core/issues/138) |
| [#235](https://github.com/dwenzel/t3import_export/issues/235) | `LookUpDB` and `SetL10nParent` deprecated in favour of the core lookup (`processor.lookup@1`, core 0.11.0); joins, `groupBy`, SQL parts, `childRecords` and TCA-based field names have no core equivalent yet | core [#139](https://github.com/CPS-IT/import-export-core/issues/139) |
| [#236](https://github.com/dwenzel/t3import_export/issues/236) | FAL implementation of the core file storage interface; `MoveFile` and `WriteFile` as adapters | core [#140](https://github.com/CPS-IT/import-export-core/issues/140) |
| [#237](https://github.com/dwenzel/t3import_export/issues/237) | Export module returns downloads as a response; `DownloadFileStream` deprecated (no core change, can come earlier) | |

## 5.0.0: TYPO3 15

TYPO3 15 is not released yet. Work on it happens in the draft pull request
[#121](https://github.com/dwenzel/t3import_export/pull/121); it waits for
TYPO3 15 and for the development tools that support it.

| Issue | Item |
|-------|------|
| [#116](https://github.com/dwenzel/t3import_export/issues/116) | TYPO3 15 support; depends on [dwenzel/t3extension_tools#22](https://github.com/dwenzel/t3extension_tools/issues/22) |
| [#238](https://github.com/dwenzel/t3import_export/issues/238) | Remove the components and helpers deprecated in 4.x |
| [#143](https://github.com/dwenzel/t3import_export/issues/143) | Documentation with the TYPO3 render-guides |

## Related: t3extension_tools

The extension requires
[t3extension_tools](https://github.com/dwenzel/t3extension_tools). Its work is
tracked in that repository: TYPO3 15 support
([#22](https://github.com/dwenzel/t3extension_tools/issues/22)), code
([#37](https://github.com/dwenzel/t3extension_tools/issues/37),
[#38](https://github.com/dwenzel/t3extension_tools/issues/38),
[#40](https://github.com/dwenzel/t3extension_tools/issues/40),
[#41](https://github.com/dwenzel/t3extension_tools/issues/41),
[#53](https://github.com/dwenzel/t3extension_tools/issues/53)) and
documentation
([#42](https://github.com/dwenzel/t3extension_tools/issues/42),
[#43](https://github.com/dwenzel/t3extension_tools/issues/43),
[#44](https://github.com/dwenzel/t3extension_tools/issues/44),
[#45](https://github.com/dwenzel/t3extension_tools/issues/45),
[#47](https://github.com/dwenzel/t3extension_tools/issues/47),
[#48](https://github.com/dwenzel/t3extension_tools/issues/48)).
