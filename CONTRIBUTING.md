# Contributing to Lang

Thanks for helping. The data model and its reasoning are in [docs/architecture.md](docs/architecture.md), and the plan is in [docs/roadmap.md](docs/roadmap.md).

## Coding standards

Code follows the [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/). The minimum versions are in the header of `lang.php`.

New functions, hooks and classes use `@since n.e.x.t`. The release replaces it with the version number.

## Pull requests

- **Start the title with a [conventional commit](https://www.conventionalcommits.org/) type**, such as `feat:`, `fix:` or `docs:`. Pull requests are squashed, so the titles make up the history and the changelog of each release.
- The types are `feat`, `fix`, `perf`, `refactor`, `docs`, `build`, `revert`, `test`, `ci`, `chore` and `style`. `feat` means a minor version and `fix` a patch version. `feat!:` or `fix!:` marks a breaking change; use `!` only on `feat`, `fix` or `perf`.
- **Props.** Props Bot comments on each pull request with everyone who took part. Whoever merges pastes its `Co-authored-by` lines at the bottom of the squash commit message, which is what credits people on WordPress.org. Add the `props-bot` label to refresh the comment.

## Releases

1. Run `bash bin/sync-versions.sh X.Y.Z` and open a `chore: release X.Y.Z` pull request. It updates `lang.php` and every `n.e.x.t`.
2. After it merges, tag `vX.Y.Z` on `main` and create the GitHub release with the changes since the last tag.
3. Run `bash bin/build-zip.sh` and attach `lang.zip` to the release. It leaves out the files listed in `.distignore`. That ZIP is what goes to WordPress.org.

## Use of AI tools

You can use AI tools to contribute. Say which tools you used and how much of the pull request they wrote, and review everything before you submit it. See the [WordPress AI Guidelines](https://make.wordpress.org/ai/handbook/ai-guidelines/).
