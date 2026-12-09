# Contributing to Lang

Thanks for helping. The data model and its reasoning are in [docs/architecture.md](docs/architecture.md), and the plan is in [docs/roadmap.md](docs/roadmap.md).

## Coding standards

Code follows the [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/). The minimum versions are in the header of `lang.php`.

New functions, hooks and classes use `@since n.e.x.t`. The release replaces it with the version number.

## Pull requests

- **Start the title with a [conventional commit](https://www.conventionalcommits.org/) type**, such as `feat:`, `fix:` or `docs:`. Pull requests are squashed, and release-please writes the changelog and picks the next version from those titles. A title without a type is left out of the changelog.
- The types are `feat`, `fix`, `perf`, `refactor`, `docs`, `build`, `revert`, `test`, `ci`, `chore` and `style`. `feat` bumps the minor version and `fix` the patch version. `feat!:` or `fix!:` marks a breaking change; use `!` only on `feat`, `fix` or `perf`.
- **Props.** Props Bot comments on each pull request with everyone who took part. Whoever merges pastes its `Co-authored-by` lines at the bottom of the squash commit message, which is what credits people on WordPress.org. Add the `props-bot` label to refresh the comment.

## Releases

1. Every push to `main` updates an open release pull request with the changelog and the next version. `bin/sync-versions.sh` copies that version into `lang.php` and over every `n.e.x.t`.
2. Merging the release pull request tags `vX.Y.Z`, publishes the GitHub release and attaches `lang.zip`, built by `bin/build-zip.sh` without the files listed in `.distignore`.
3. The ZIP is what goes to WordPress.org.

## Use of AI tools

You can use AI tools to contribute. Say which tools you used and how much of the pull request they wrote, and review everything before you submit it. See the [WordPress AI Guidelines](https://make.wordpress.org/ai/handbook/ai-guidelines/).
