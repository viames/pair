# Releasing Pair

This document covers the Pair 5 local preview, the stable Pair 4 release
workflow and the Pair 3 maintenance line.

## Branch strategy

- `main`: development branch for Pair v4. Published tags identify stable releases.
- `v5`: Pair 5 preview development. The full package metadata
  declares `dev-v5` as `5.x-dev`. The preview install uses the explicit
  local version `5.0.0-dev`.
- `v3`: Pair v3 maintenance branch.
- Short-lived work branches should start from the target maintenance branch or from `main`.

## Stable and Development Lines

- Keep Pair 5 changes on `v5`.
- Keep Pair v4 fixes and compatible features on `main`.
- Keep Pair v3-compatible maintenance fixes on `v3`.
- Backport fixes from `main` to `v3` only when they are compatible with Pair v3.
- Keep docs, upgrade notes, and Composer metadata aligned with the branch being released.
- Reserve backward-incompatible public API changes for the next major version.

## Verify the Pair 5 preview

From the Pair 5 checkout, run the local release checks.

```sh
composer install
composer validate --no-check-publish
composer analyse
composer test
node --test tests/js/*.test.cjs
composer test:install
```

The [preview guide](UPGRADE_V5.md#installation) shows how to build and install
the local editions. Check both installations and the optimized API size through
[the Composer suite](tests/Integration/Composer/README.md). A coordinated
starter check requires a checkout that accepts Pair 5.

The preview follows the local distribution workflow. Any public release needs
its own versioned Composer instructions and corresponding wiki links.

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
- GitHub Pages renders `index.md`, which includes `README.md`; keep presentation content in the README instead of maintaining a second copy.
- After publishing, verify the Pages quick start and wiki home display the new version.
- Confirm upgrade scripts and migration notes still match the published major version.
- Write GitHub Release notes with breaking changes, upgrade steps, and manual rollback instructions.

## Coordinated Pair 4 starter release

Starter 4.0.0 requires Pair ^4.1.12. Run the coordinated installation
check from a Pair 4 framework checkout with the matching starter checkout and
follow that branch’s [stable release workflow](https://github.com/viames/pair/blob/main/RELEASING.md#coordinated-pair-4-starter-release).

Publish the framework release first and verify that Composer can resolve its
stable tag. Then follow the [starter release procedure](https://github.com/viames/pair_boilerplate/blob/main/RELEASING.md),
publish its stable tag and verify the default public `composer create-project`
command again without local repositories or `dev-main`. Update the README and
wiki quick starts only after that public path succeeds. Preparing or publishing
these packages does not update or deploy consuming applications.
