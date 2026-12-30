# Releasing Pair

This document defines the Git workflow for releasing Pair 4 from `main` and maintaining the previous Pair 3 line on `v3`.

## Branch strategy

- `main`: development branch for Pair v4. Published tags identify stable releases.
- `v5`: Pair 5 preview. Follow its [coordinated prerelease procedure](https://github.com/viames/pair/blob/v5/RELEASING.md#coordinated-pair-5-prereleases) for the full framework, API edition and standalone demo.
- `v3`: Pair v3 maintenance branch.
- Short-lived work branches should start from the target maintenance branch or from `main`.

## Stable and Development Lines

- Keep Pair v4 fixes and compatible features on `main`.
- Keep Pair v3-compatible maintenance fixes on `v3`.
- Backport fixes from `main` to `v3` only when they are compatible with Pair v3.
- Keep docs, upgrade notes, and Composer metadata aligned with the branch being released.
- Reserve backward-incompatible public API changes for the next major version.

## Tagging rules

- Stable Pair 3 releases use normal semver tags: `3.0.0`, `3.0.1`, `3.1.0`.
- Stable Pair 4 releases use normal semver tags: `4.0.0`, `4.0.1`, `4.1.0`.
- Pre-releases use semver suffixes such as `4.1.0-beta.1` or `5.0.0-rc.1`.
- Tags must be created from a clean commit on the intended branch.
- Never move an existing published tag.

## Stable Pair 3 Release Sequence

```sh
git switch v3
vendor/bin/phpunit -c phpunit.xml.dist
```

Use the tagging and publication steps below with the next unused `3.x.y` version.

## Stable Pair 4 Release Sequence

```sh
git switch main
composer install
composer test
node --test tests/js/*.test.cjs
```

After the release checklist passes and the release commit is on the target
branch upstream, set `PAIR_RELEASE_TAG` to the intended unused version and tag
the verified commit:

```sh
git status --short
git tag -a "${PAIR_RELEASE_TAG:?Set the intended version}" -m "Pair ${PAIR_RELEASE_TAG}"
git push origin "refs/tags/${PAIR_RELEASE_TAG}"
```

Create the GitHub Release from that tag and include upgrade, compatibility and
rollback notes. Verify the version is available on Packagist before updating
consumer instructions.

## Composer and Packagist notes

- Pair 3 consumers should install `^3.0`.
- Pair 4 consumers should use the recommended constraint documented in `README.md`.
- `main` carries `extra.branch-alias.dev-main = 4.x-dev`.
- If you want a tracked development line for Pair 3, add `extra.branch-alias.dev-v3 = 3.x-dev` on `v3`.

## Release checklist

- Run the full test suite before tagging. For native client changes, also run
  the checks listed in the [iOS](docs/MOBILE_IOS_STACK.md#required-checks) or
  [Android](docs/MOBILE_ANDROID_STACK.md#required-checks) guide.
- Run `composer test:install` for changes to binaries, packaging or Composer metadata.
- For database changes, run the [MySQL integration suite](tests/Integration/MySql/README.md)
  on the supported PHP/MySQL matrix as well. A green unit suite alone does not
  verify MySQL server compatibility.
- Update the stable version and Composer constraint in `README.md` and the wiki `Home` page.
- Replace unreleased labels in `README.md`, `UPGRADE_V4.md` and the wiki with the
  actual release version when publishing the corresponding changes; do not
  describe them as part of an earlier published tag.
- Verify `composer.json` requirements and documentation links match the release.
- GitHub Pages renders [index.html](index.html) on `main`. It includes the section of `README.md` after `<!-- website-guide -->`. Check the preview link and stable version in both files and in the wiki. Keep benchmark labels tied to the packages actually measured.
- After publishing, verify the Pages quick start and wiki home display the new version.
- Confirm upgrade scripts and migration notes still match the published major version.
- Write GitHub Release notes with breaking changes, upgrade steps, and manual rollback instructions.

## Coordinated Pair 4 starter release

Starter 4.0.0 requires Pair ^4.1.12. Use the [separate stable checkout](tests/Integration/Composer/README.md#include-the-starter)
with `composer test:install -- ../pair-boilerplate-4`, including the starter's optional
disposable MySQL test. Local artifact versions are fixtures, not published tags.

Publish the framework release first and verify that Composer can resolve its
stable tag. Then follow the [Pair 4 starter release procedure](https://github.com/viames/pair_boilerplate/blob/4.0.0/RELEASING.md),
publish its stable tag and verify the [stable quick start](README.md#quick-start)
command again without local repositories or `dev-main`. Update the README and
wiki quick starts only after that public path succeeds. Preparing or publishing
these packages does not update or deploy consuming applications.
