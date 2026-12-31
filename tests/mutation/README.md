# Mutation testing

The unit tests and the code have one author, so a green suite says little by itself. This check asks the other
question: **when the code is wrong, does a test fail?**

Pest changes one detail of the code at a time (a *mutant*: `>` becomes `>=`, a call is removed, a `return` comes too
early) and runs the tests that execute that line. A mutant no test notices *survived*: the suite would let that wrong
answer through. The **score** is the share of mutants that were noticed. Code that no test runs counts against it.

## Run it

```bash
composer mutate                                                            # everything, about one minute on 8 cores
tests/mutation/run.sh --path=modules/filterloadmore/src/Request.php --min=0  # one class, while you write its tests
tests/mutation/run.sh --id=01612b013a4aa10d                                # one mutant again, by the id printed with it
```

It needs PHP with a coverage driver (pcov). Where PHP has none, the script starts itself again in a PHP 8.4 container
(`Dockerfile`, built on first use on top of the lab's WordPress image). The container gets a copy of the repo, no
network and no privileges: a mutant is this plugin with a fault put in, and one of them can write or delete files. CI
installs pcov itself (job *Mutation tests*) and needs no container.

Mutated: `modules/filterloadmore/src` (the core: what is read from the address, the links, the lists, the texts) and
`modules/filterloadmore-wordpress/src/Updates.php` (the update notice). The rest of the adapters has unit tests with
doubles of each CMS (`PostListsTest`, `ArticleListsTest`) and is tested against real sites (`tests/e2e/`), not here. A new
path goes into `paths` in `settings` **and** into `<source>` in `phpunit.xml`; without the second, every mutant in it
counts as not covered.

## The number

`min` in `settings` (beside `run.sh`) is the lowest score a run may have; below it the command fails. It only moves up:
raise it when the score has risen by a whole percent.

| Run | Mutants | Noticed | Survived | Not covered | Score |
|---|---|---|---|---|---|
| 2026-12-31, first | 783 | 704 | 56 | 23 | 89.91 % |
| 2026-12-31, with a number as a parameter name and a broken child in a layout | 783 | 706 | 55 | 22 | 90.17 % |

The unit tests of the core were completed before the first run: whole results, the limits at their edges, the markup of
the three elements (`TemplatesTest`), the assets.

## When the score falls

A change came in without a test that would notice it going wrong.

1. Read the list above the score: every survivor has its file and line, the change that was made, and an id.
2. For each one in the code you changed, write the test that fails with that change. Compare whole results (`toBe`):
   a `toContain` lets output through that is wrong beside the match.
3. A mutant that no input can tell from the code is *equivalent*. Add it to the groups below, with the reason.
4. Never lower `min` to get a push through. If the score fell because code was removed, say so in the commit.

## Survivors that stay

**Not covered, 22.** All on lines PHP does not execute: constants and property defaults. Pest reports a mutant there as
not covered whatever the tests do. What they hold is tested through the code that reads them: each limit of the address
at its edge (page 10000 and 10001, ten values, 200 bytes, 2000 bytes of other parameters), the form of a parameter name,
both slots of the further sort fields, a new list.

**Survived, 55.** Read one by one on 2026-12-31. No input was found that tells them apart:

| Kind | Mutants |
|---|---|
| A default nobody can see: `?? ''` → `?? 'PEST Mutator was here!'`, then compared with fixed words or read as an ID; a total that is not known on a page that is never reached | 18 |
| A cast that changes nothing: a node of a layout is read the same as object and as array, a number becomes text anyway | 14 |
| `Translations::file()`: the file with the exact name. One file per language today, so the fallback finds the same one; a second variant of a language needs a test here | 7 |
| `true` → `false` in an array of which only the keys are read | 3 |
| Limits one off that mean the same: `explode()` with 3 parts of which the first is read, page 0 for page 1, a gap of pages that the line before has handled, a length that a later check refuses | 8 |
| The rest: a cache (`??=`), a `return` before a loop with nothing to do, a `sort()` of sorted numbers, the end of the log line, a type check before another one | 5 |

## Traps

- **Never pass `--processes`.** Pest hands it to the run of every mutant, PHPUnit refuses the unknown option, and a run
  that fails counts as a mutant noticed: 100 % of the covered code, meaning nothing. `--parallel` alone uses the CPUs
  the process may use.
- **Every test file must run alone.** `--parallel` gives each file its own process; a class or function defined in
  another test file is not there. Helpers shared by test files are in `tests/Support/`.
- **`composer mutate` has no time limit** (Composer stops other scripts after 300 seconds).
- Ids change with the path of the repo and with every edit of the file: they are good for one sitting.
