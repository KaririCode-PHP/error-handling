# Exception 3.x baseline

Owner direction: 2026-12-28.

Universal failure integration targets KaririCode Exception 3.x or a subsequently admitted compatible major. Exception 2.x is outside the target architecture. Do not introduce dual-major constraints, legacy adapters or conditional compatibility paths. Existing 2.x constraints are migration work, not supported target configurations.

This supersedes the legacy compatibility assumptions in the P0 study and scenario plan. Coordinate with PR #9 and the ecosystem upgrade; inspect actual Exception 3.x APIs, align dependencies and lockfiles using the admitted DevKit, and verify cross-package resolution before integration. Future majors require explicit compatibility evidence; do not use unbounded Composer constraints.

This decision does not waive Specification, ARFA or admission gates. No production dependency or lockfile was changed by this document.
