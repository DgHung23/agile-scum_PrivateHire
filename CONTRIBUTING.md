# How the team works in this repository

## Branches
- `main` always runs from a fresh install with seed data (Definition of Done P2).
- One branch per user story: `feature/US-15-calculate-fare`. Set-up work uses `chore/...`,
  documentation `docs/...`.
- A story branch is merged into `main` only when the story meets the Definition of Done (C1 to C8) and a Developer other than the author has reviewed it. The reviewer makes the merge, so the merge commit shows who reviewed (C3).
- Work is pushed every day and the story branch is kept up to date with `main` before the merge.
- Each sprint ends with an annotated tag on `main`: `sprint-0`, `sprint-1`, `sprint-2`, `sprint-3`.

## Commit messages
```
US-15: Add tiered distance fare and cab factor

Implements rules E1 and E5. Fare is computed in whole pence.
```
- Start with the story ID when the commit works on a story. Otherwise use `chore:`, `docs:`,
  `test:`, `fix:` or `feat(area):`.
- Name the business rules (A1 to N5) that the change implements.

## Definition of Done checklist (story level, report Appendix H.3)
- [ ] Every acceptance criterion passes when another team member runs the app (S1)
- [ ] Test cases written with rule code, test data, expected and actual result (S2)
- [ ] Business rules in services or models, never in views (S3)
- [ ] Role and ownership checked on the server for every page and action (S5)
- [ ] Prices, fees and discounts only calculated on the server, in pence (S6)
- [ ] Staff, driver and Admin actions write an audit entry (S7)
- [ ] External services called through their adapter class (S8)
- [ ] Works on a laptop and at phone width; driver screens fit a phone (S9)
- [ ] Inputs validated with a message next to the field; no PHP warning shown (S10)
- [ ] Earlier stories still pass (S11)
- [ ] Security: hashed passwords, CSRF token, bound SQL parameters, escaped output (S13)
