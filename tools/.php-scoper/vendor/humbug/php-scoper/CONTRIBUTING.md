## Contributing

1. [Commands](#commands)
1. [Tests](#tests)
    1. [Specs](#specs)
    1. [End-to-end tests](#end-to-end-tests)
    1. [Mutation testing](#mutation-testing)
1. [Benchmark](#benchmark)

For an overview of how PHP-Scoper works, refer to the
[Architecture][architecture] documentation.


### Commands

The most common commands, such as fixing the coding style or running the tests,
are registered in the project `Makefile`.

```bash
# Print the list of available commands
make
# or
make help
```

Install the dependencies with `make vendor` rather than `composer install`, as
it first sets `COMPOSER_ROOT_VERSION` from `.composer-root-version`. This file
is kept up to date by the `composer-root-version-checker` sub-project
(`make composer_root_version_update`). Alternatively, [direnv] loads the
`.envrc` file, which includes `COMPOSER_ROOT_VERSION`.

The development tools (PHPStan, Rector and PHP-CS-Fixer) are installed in
isolation under `vendor-bin/` with
[bamarni/composer-bin-plugin][composer-bin-plugin].

To run a single PHPUnit test:

```bash
bin/phpunit tests/Path/To/SomeTest.php
bin/phpunit --filter=test_name
```

To run only the [specs](#specs) and the tests of the specs framework:

```bash
bin/phpunit --group=specs
```


### Tests

#### Specs

The project has unit tests. However, PHP-Scoper is tightly coupled to
[PHP-Parser][php-parser], and the behaviour of the
[node visitors][node-visitors] depends largely on how they are combined. For
this reason, the scoping of PHP files is covered by an extensive integration
test suite: [PhpScoperSpecTest][PhpScoperSpecTest], in particular
`test_can_scope_valid_files()`. This test collects the specification files
from `_specs` or, if that directory is empty, from `specs`. A specification file
returns an array with a `meta` entry and the list of specifications, for
example:

```php
<?php

declare(strict_types=1);

use Humbug\PhpScoper\SpecFramework\Config\Meta;
use Humbug\PhpScoper\SpecFramework\Config\SpecWithConfig;

return [
    // Default configuration for every specification of this file. Only the
    // title is required: it identifies what the file covers. Refer to Meta for
    // the other settings and their default values, e.g. `prefix: 'Humbug'`.
    'meta' => new Meta(
        title: 'Class declaration',
    ),

    // A specification that uses the configuration of "meta" is a string, keyed
    // by its description. The `----` delimiter separates the original PHP code
    // (first part) from the expected scoped code (second part).
    'Declaration in a namespace' => <<<'PHP'
        <?php

        namespace Acme;

        class Foo {}
        ----
        <?php

        namespace Humbug\Acme;

        class Foo
        {
        }

        PHP,

    // A specification can override any setting of "meta" except the title.
    'Declaration in the global scope with the global classes exposed' => SpecWithConfig::create(
        exposeGlobalClasses: true,
        expectedRecordedClasses: [
            ['Foo', 'Humbug\Foo'],
        ],
        spec: <<<'PHP'
            <?php

            class Foo {}
            ----
            <?php

            namespace Humbug;

            class Foo
            {
            }
            \class_alias('Humbug\Foo', 'Foo', \false);

            PHP,
    ),
];
```

A few more rules apply:

- To check that scoping fails, leave the part after the `----` delimiter empty.
- `minPhpVersion` and `maxPhpVersion` skip a specification when the PHP version
  is outside that range. They take a version ID like `PHP_VERSION_ID`, e.g.
  `80_100` for PHP 8.1.
- `phpVersionUsed` parses and prints the code for that PHP version instead of
  the one running the tests. The `minPhpVersion` and `maxPhpVersion` checks
  then compare against it as well.
- `preserveFormatting` prints the scoped code keeping the original formatting.
  It is enabled by default, like the [`preserve-formatting`][preserve-formatting]
  setting.
- A specification fails if its input has no PHP opening tag (`<?php` or `<?=`),
  since PHP then reads the whole input as inline HTML and nothing is scoped.
  Set `allowNonPhpCode: true` when the specification is about such an input.
- `expectedRecordedFunctionSignatures` lists the signatures recorded for the
  [function aliases][function-aliases] of functions with by-reference
  parameters. Each one is written like the declaration its alias copies, e.g.
  `'function foo(&$counter)'` or `'function &Acme\bar($a = 10, &$b = null)'`.
  Like `expectedRecordedClasses` and `expectedRecordedFunctions`, it defaults
  to none.


##### Organisation

The specification files are grouped by the construct whose scoping they test,
one folder per construct:

| Folder                                                     | Content                                                                                                                                            |
|------------------------------------------------------------|----------------------------------------------------------------------------------------------------------------------------------------------------|
| `class-declaration`                                        | Declarations of classes, interfaces, traits, enums and anonymous classes, and of their members.                                                    |
| `function-declaration`                                     | Declarations of functions, closures and arrow functions, including conditional declarations.                                                       |
| `const-declaration`                                        | Declarations of constants.                                                                                                                         |
| `class-const`, `class-static-prop`, `new`, `static-method` | Usages of a class name: class constant fetch, static property fetch, `new` expression and static method call.                                      |
| `function`                                                 | Function calls.                                                                                                                                    |
| `const`                                                    | Constant fetches.                                                                                                                                  |
| `use`                                                      | Use statements.                                                                                                                                    |
| `string-literal`                                           | Strings that may name a symbol, e.g. `class_exists('Acme\Foo')`.                                                                                   |
| `expression`                                               | Expressions and clauses that reference a class: `instanceof`, `catch`, casts, `match`, `throw`, the pipe operator.                                 |
| `types`                                                    | Union, intersection and DNF types.                                                                                                                 |
| `special-keywords`                                         | `self`, `static`, `parent`, and reserved words used as names.                                                                                      |
| `namespace`                                                | Namespace declarations and the wrapping of global code in the prefix namespace.                                                                    |
| `config`                                                   | Behaviour of the symbols configuration that applies to every kind of symbol: excluded, exposed and internal symbols, case sensitivity, the prefix. |
| `printing`                                                 | Printing of the scoped code, with and without preserving the formatting.                                                                           |

Put a specification in the folder of the construct it tests. A feature of a
recent PHP version goes in that folder too, e.g. property hooks in
`class-declaration`, not in a folder per PHP version. Use `config` only when
the specification is about the configuration itself rather than a construct.

Inside a folder, file names are in kebab case and do not repeat the folder
name, e.g. `use/class.php`, not `use/use-class.php`.

The usage folders (`class-const`, `class-static-prop`, `new`, `static-method`,
`function` and `const`) each cover the same matrix, and name their files
`<scope>-<parts>[-with-use|-with-aliased-use][-with-<setting>].php`:

- `<scope>` is where the code is: `global-scope` or `namespace`.
- `<parts>` is the number of parts of the name as written in the code,
  ignoring a leading backslash: `single-part` (`Foo`, `\Foo`), `two-parts`
  (`Foo\Bar`) or `three-parts` (`Foo\Bar\Baz`).
- `-with-use` and `-with-aliased-use` mean the name goes through a use
  statement, aliased or not, which imports the whole name or only its first
  part.
- `-with-<setting>` names the setting shared by every specification of the
  file, e.g. `-with-global-exposed`. See below for when to use it.

For example, `new Baz()` after `use Foo\Bar as Baz;` in a namespace belongs in
`new/namespace-single-part-with-aliased-use.php`. The four class folders cover
the same cases with the same file names.

A file covers one shape of code: where the code is and how the name is
written. Inside it, put the specifications that differ only by what the symbol
is: a user symbol, an internal symbol, an excluded or exposed symbol, a symbol
of an excluded or exposed namespace. A reviewer then sees side by side how the
same code is scoped in each case.

For example, `const/global-scope-single-part.php` covers a constant fetched
with a single-part name in the global scope, `FOO` or `\FOO`. It holds
specifications such as:

- `'Constant fetch of a global constant'`, with no setting;
- `'Constant fetch of an internal constant'`, with `PHP_EOL`;
- `'Constant fetch of an excluded constant'`, with
  `excludeConstants: ['FOO']`;
- `'Constant fetch of an exposed constant'`, with `exposeConstants: ['FOO']`.

The same fetch in a namespace is another shape of code, so it goes in
`const/namespace-single-part.php`, not in the same file.

A file stays small enough to review at once. There is no fixed limit: a file
of short specifications, e.g. one-line fetches of a constant, can hold many of
them, while a few specifications with long input already make a file hard to
follow. When a file gets too long to review, move the specifications that share
one setting into a sibling file named after that setting, and set it once in
the `meta` of that file. For example, the specifications of
`const/global-scope-single-part.php` that need the global constants exposed
move to:

```
const/
├── global-scope-single-part.php                      # FOO, \FOO
└── global-scope-single-part-with-global-exposed.php  # FOO, \FOO with the global constants exposed
```

```php
// const/global-scope-single-part-with-global-exposed.php
return [
    'meta' => new Meta(
        title: 'Constant fetch of a global constant in the global scope with the global constants exposed',
        exposeGlobalConstants: true,
    ),

    'Constant fetch of a global constant' => <<<'PHP'
        // ...
        PHP,
];
```

Each specification of that file then needs no `SpecWithConfig` for the
setting, and the reader sees it once at the top.

Use the same suffix for the same setting in every folder. For example,
`function/global-scope-single-part-with-global-exposed.php` sets
`exposeGlobalFunctions: true`, like its `const` counterpart sets
`exposeGlobalConstants: true`.

Split only by a setting that changes every specification of the file, such as
`expose-global-constants` or the global namespace excluded. Do not split by the
kind of symbol, e.g. one file for excluded constants and another for exposed
constants, even though each case has its own setting: these are the cases a
reviewer needs side by side.


##### Writing a specification

The title of a file, in `meta`, is a noun phrase in sentence case without a
trailing period, e.g. `'Union types'`, not `'Ensures union types are
scoped.'`. It is the first argument of `Meta` and it is unique across all the
files. In the usage folders, it follows the file name, e.g.
`'New expression of a single-part class name imported with an aliased use
statement in a namespace'`.

A feature added after the minimum PHP version supported by PHP-Scoper (8.2)
gets the PHP version in its title, e.g. `'Property hooks (PHP 8.4)'`, and sets
`phpVersionUsed` to that version (`80_400`). Link its RFC in a comment above
`return`, e.g. `// https://wiki.php.net/rfc/property-hooks`.

Each specification has a key that says what makes it different from the others
in the file, e.g. `'New expression of an excluded class'`, not
`'Regression test'` or `'New expression (2)'`. Keys are in sentence case
without a trailing period. In the usage folders, each folder starts its keys
with the same words: "Class constant fetch", "Static property fetch", "New
expression", "Static method call", "Function call" or "Constant fetch".

Use the same words for the same things:

| Write                                      | For                                                                |
|--------------------------------------------|--------------------------------------------------------------------|
| in the global scope / in a namespace       | Where the code is.                                                 |
| global class / namespaced class            | Where the symbol is declared: the global namespace or another one. |
| FQ                                         | A fully qualified name, e.g. `\Foo\Bar`.                           |
| internal                                   | A symbol of PHP or of an extension, e.g. `DateTime`. Not "native". |
| excluded class                             | A class listed in `exclude-classes`.                               |
| class of an excluded namespace             | A class of a namespace listed in `exclude-namespaces`.             |
| with the global namespace excluded         | `exclude-namespaces` matching the global namespace, e.g. `'/^$/'`. |
| exposed class / class exposed with a regex | A class listed in `expose-classes`, by name or by regex.           |
| class of an exposed namespace              | A class of a namespace listed in `expose-namespaces`.              |
| with the global classes exposed            | `expose-global-classes` enabled.                                   |
| imported with a use statement              | `use Foo\Bar; Bar::X`. Write "with", not "via".                    |
| imported with an aliased use statement     | `use Foo\Bar as Baz; Baz::X`.                                      |
| partially imported with a use statement    | `use Foo; Foo\Bar::X`.                                             |

The same words apply to functions and constants, e.g. "excluded function" or
"with the global constants exposed".

The content of a specification follows these rules:

- Every setting changes the scoped code or the recorded symbols. A setting
  that changes neither makes the reader believe the specification tests
  something it does not; remove it.
- Each specification tests something no other specification of the file
  tests.
- The input is valid PHP, unless that is the point of the specification: no
  symbol or parameter declared twice, an interface extends interfaces, a
  backed enum has a type.
- `expectedRecordedClasses`, `expectedRecordedFunctions` and
  `expectedRecordedFunctionSignatures` are only set when not empty.
- In `SpecWithConfig::create()`, the PHP version settings come first, then the
  prefix, the symbols configuration and the expected recorded symbols, and
  `spec` last.
- A specification describes the correct behaviour. If PHP-Scoper produces
  wrong code, open an issue rather than adding a specification that expects
  it.


##### Debugging

As the number of specification files is large, debugging them can be tedious.
Two measures help with this:

- On failure, the error message is comprehensive: it includes the
  specification title, the configuration used, the input file content, the
  expected result and the diff.
- To debug a single file or a small set of files, move the specification files
  from `specs` to `_specs`, as `specs` is only used when `_specs` is empty.
  Remember to move them back afterwards: the CI ensures `_specs` is empty.


#### End-to-end tests

Scoping is a delicate process with many autoloading concerns, which is why
end-to-end tests are required. They are configured in the `Makefile`. The
fixtures are usually declared under `fixtures/setX` and the results written to
`build/setX`. Most of them build a scoped PHAR with [Box][box] and compare its
output with the fixture `expected-output` file. Refer to the `e2e` and `e2e_*`
commands in the `Makefile` for more details.

A new end-to-end test must be registered in:

- `.makefile/e2e.file`, which declares the `e2e_XXX` rule;
- the `e2e` rule of the `Makefile`;
- the GitHub Actions workflow `.github/workflows/e2e-tests.yaml`.

The tests under `tests/AutoReview` check that these remain in sync.


#### Mutation testing

[Infection][infection] checks that the tests catch changes in the code. It
needs a coverage driver. The CI uses [Xdebug][xdebug], and the `make` commands
below enable its coverage mode.

On pull requests, the CI runs Infection only on the lines the pull request adds
or changes. It fails if a test covers one of these lines but no test fails
when Infection changes it. Run the same check locally with:

```bash
make infection
```

Locally, Infection compares your changes with the default branch of the
`origin` remote.

The project has no Infection baseline: every escaped mutant on a changed line
fails the check. Infection lists them in its output, in
`build/infection/infection.html`, and, on pull requests, as annotations on the
changed lines. For each escaped mutant, either:

- Add or improve a test so that it fails with the mutation.
- If the mutation is a false positive or not worth testing, ignore it with an
  `@infection-ignore` comment that names the mutator and explains why.

A false positive is a mutation that does not change the behaviour, for example
removing an early return that only skips work. A mutation is not worth testing
when the change it makes does not matter to users, for example a different
error message wording. Write the explanation on the line above the annotation:

```php
// False positive: the early return only skips parsing files that cannot
// contain the symbol, the result is the same without it.
// @infection-ignore ReturnRemoval
if (!str_contains($contents, 'Symfony')) {
    return $contents;
}
```

The annotation applies to the statement or expression right below it and to
everything inside it. To ignore several mutators, separate their names with
commas. Name the mutators rather than using `@infection-ignore-all`, so that
the other mutations are still checked.

Infection skips the mutants that only the [specs](#specs) cover:
[PhpScoperSpecTest] takes longer to run than the `timeout` set in
`infection.json5`. A skipped mutant does not fail the check, but no test
checked it either. Check that a specification fails with the mutation, then
ignore it with an `@infection-ignore` comment that refers to this section.

Infection does not run the tests of the `integration` group: they are marked
with `#[CoversNothing]`, so they cannot kill a mutant. A test that covers
nothing must be in this group, and a test in this group must cover nothing.
`tests/AutoReview/TestGroupsTest.php` checks this.

To run Infection on the whole source code, use `make infection_all`. This takes
much longer.


### Benchmark

`make benchmark` parses and traverses the PHP files of `vendor/` in memory with
the default configuration, without searching, printing or dumping files. The
files are collected in `build/benchmark/corpus.serialized`, which is rebuilt
when `vendor/` or `benchmark/create-corpus.php` changes.

To compare two checkouts with [hyperfine]:

```bash
hyperfine --warmup=1 --runs=5 \
    --command-name=branch 'make benchmark' \
    # You could also have main checked out in a different directory and be able
    # to benchmark it at the same time.
    --command-name=main 'make --directory=../php-scoper-main benchmark' \
```

Both checkouts must have the same `composer.lock`. Indeed, the corpus uses those
files so different vendor content would result in different results.


### Releasing

Immutable releases are enabled: once a release is published, its tag and assets
can no longer change. The PHAR is therefore attached to a draft release before
it is published. Releases are always made from `main`.

1. Actions → Release → Run workflow, on `main`, with the version to release
   (e.g. `0.18.21`, or `1.0.0-rc.1`).
2. The workflow builds and signs the PHAR, then creates a draft release with
   generated notes and the PHAR and its signature attached. The tag does not
   exist yet.
3. Review the draft, edit the release notes and click **Publish release**. This
   creates the tag on the commit the PHAR was built from, and triggers the
   publication of the Docker image.

If the draft is wrong (e.g. a fix landed in the meantime), delete it and run the
workflow again: nothing is final until the draft is published.


<br />
<hr />

« [Back to Table of Contents](README.md#table-of-contents) »


[architecture]: docs/architecture.md#architecture
[box]: https://github.com/humbug/box
[composer-bin-plugin]: https://github.com/bamarni/composer-bin-plugin
[direnv]: https://direnv.net/
[hyperfine]: https://github.com/sharkdp/hyperfine
[infection]: https://infection.github.io/
[xdebug]: https://xdebug.org/
[node-visitors]: https://github.com/humbug/php-scoper/tree/main/src/PhpParser/NodeVisitor
[php-parser]: https://github.com/nikic/PHP-Parser
[PhpScoperSpecTest]: tests/Scoper/PhpScoperSpecTest.php
[function-aliases]: docs/further-reading.md#function-aliases
[preserve-formatting]: docs/configuration.md#preserve-formatting
