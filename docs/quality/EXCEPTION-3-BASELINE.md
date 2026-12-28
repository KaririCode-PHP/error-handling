# Exception 3.x baseline

Owner direction: 2026-12-28.

Universal failure integration targets KaririCode Exception 3.x or a subsequently admitted compatible major. Exception 2.x is outside the target architecture. Do not introduce dual-major constraints, legacy adapters or conditional compatibility paths. Existing 2.x constraints are migration work, not supported target configurations.

This supersedes the legacy compatibility assumptions in the P0 study and scenario plan. Coordinate with PR #9 and the ecosystem upgrade; inspect actual Exception 3.x APIs, align dependencies and lockfiles using the admitted DevKit, and verify cross-package resolution before integration. Future majors require explicit compatibility evidence; do not use unbounded Composer constraints.

This decision does not waive Specification, ARFA or admission gates. No production dependency or lockfile was changed by this document.

## UEH-13 scope and inventory

The rule applies to every consumer of kariricode/exception, including development requirements, examples and transitively resolved versions. Do not renumber independent packages such as Contract to match Exception. Keep consumers without this dependency independent. A dual constraint allowing an earlier major fails the profile.

The 2026-12-28 organization inventory covered 80 repository entries. Four were archived. Of the 76 active entries, 11 root manifests were unavailable, 13 readable manifests had no direct requirement and 52 declared Exception. Of these 52, 26 targeted 3.x and 26 still targeted 2.x on main. The [public inventory](exception-consumers.csv) records manifest blob IDs, not release or admission status. Reads were independent snapshots across repositories. Missing manifests, nested projects, aliases, transitive constraints and lock freshness remain unverified by that count.

Ten older main manifests had a 3.x candidate on build/devkit-1.14.0. A blank candidate field only means no match was recorded in the sampled branches. Review existing work before preparing additional changes. Prioritize Runtime, Framework, DI and Queue for composition, then validate each application graph with its own lock. Reject legacy or mixed graphs with the [local check](../../tools/universal/README.md), run Composer resolution and the admitted DevKit for each candidate, then repeat on consuming applications. This branch composes PR #9 without changing its head. No other repository is modified.
