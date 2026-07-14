#!/usr/bin/env python3
"""Reject mutable third-party references in release-critical configuration."""

from __future__ import annotations

import re
import sys
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
SHA256 = r"sha256:[0-9a-f]{64}"
ACTION_USE = re.compile(r"^\s*uses:\s*([^\s#]+)")
ACTION_COMMIT = re.compile(r"^[^@]+@[0-9a-f]{40}$")
DOCKER_FROM = re.compile(
    r"^\s*FROM(?:\s+--platform=\S+)?\s+(?P<image>\S+)(?:\s+AS\s+(?P<alias>\S+))?",
    re.IGNORECASE,
)
DOCKER_ARG = re.compile(r"^\s*ARG\s+([A-Za-z_][A-Za-z0-9_]*)(?:=(\S+))?")
COMPOSE_IMAGE = re.compile(r"^\s{4}image:\s*([^\s#]+)")
FULL_LINE_CONTAINER = re.compile(
    rf"^\s*(?P<image>[a-z0-9][a-z0-9._-]*/[a-z0-9._/-]+:[A-Za-z0-9._-]+(?:@{SHA256})?)\s*\\?\s*$",
    re.IGNORECASE,
)
PINNED_CONTAINER = re.compile(rf"^[^\s@]+@{SHA256}$", re.IGNORECASE)
FIRST_PARTY_IMAGES = ("${BACKEND_IMAGE:?", "${WEB_IMAGE:?")


def check_workflow(path: Path, errors: list[str]) -> None:
    for number, line in enumerate(path.read_text(encoding="utf-8").splitlines(), start=1):
        action = ACTION_USE.match(line)
        if action:
            reference = action.group(1).strip("'\"")
            if reference.startswith("./"):
                continue
            if reference.startswith("docker://"):
                if not PINNED_CONTAINER.fullmatch(reference.removeprefix("docker://")):
                    errors.append(f"{path.relative_to(ROOT)}:{number}: Docker action is not digest-pinned: {reference}")
            elif not ACTION_COMMIT.fullmatch(reference):
                errors.append(f"{path.relative_to(ROOT)}:{number}: action is not pinned to a full commit SHA: {reference}")

        container = FULL_LINE_CONTAINER.match(line)
        if container and not PINNED_CONTAINER.fullmatch(container.group("image")):
            errors.append(
                f"{path.relative_to(ROOT)}:{number}: shell container image is not digest-pinned: "
                f"{container.group('image')}"
            )


def check_dockerfile(path: Path, errors: list[str]) -> None:
    lines = path.read_text(encoding="utf-8").splitlines()
    arguments = {
        match.group(1): match.group(2)
        for line in lines
        if (match := DOCKER_ARG.match(line)) and match.group(2) is not None
    }
    stages: set[str] = set()

    for number, line in enumerate(lines, start=1):
        match = DOCKER_FROM.match(line)
        if not match:
            continue

        image = match.group("image")
        digest_argument = re.search(r"@\$\{([A-Za-z_][A-Za-z0-9_]*)\}$", image)
        digest_is_pinned = bool(
            digest_argument
            and re.fullmatch(SHA256, arguments.get(digest_argument.group(1), ""), re.IGNORECASE)
        )
        if image not in stages and not PINNED_CONTAINER.fullmatch(image) and not digest_is_pinned:
            errors.append(f"{path.relative_to(ROOT)}:{number}: base image is not digest-pinned: {image}")

        alias = match.group("alias")
        if alias:
            stages.add(alias)


def check_production_compose(path: Path, errors: list[str]) -> None:
    for number, line in enumerate(path.read_text(encoding="utf-8").splitlines(), start=1):
        match = COMPOSE_IMAGE.match(line)
        if not match:
            continue
        reference = match.group(1).strip("'\"")
        if reference.startswith(FIRST_PARTY_IMAGES):
            continue
        if not PINNED_CONTAINER.fullmatch(reference):
            errors.append(
                f"{path.relative_to(ROOT)}:{number}: production service image is not digest-pinned: {reference}"
            )


def main() -> int:
    errors: list[str] = []

    workflows = sorted((ROOT / ".github" / "workflows").glob("*.yml"))
    workflows += sorted((ROOT / ".github" / "workflows").glob("*.yaml"))
    for workflow in workflows:
        check_workflow(workflow, errors)

    for dockerfile in sorted((ROOT / "docker").glob("**/Dockerfile")):
        check_dockerfile(dockerfile, errors)

    check_production_compose(ROOT / "compose.production.yaml", errors)

    if errors:
        print("Mutable release-critical third-party references detected:", file=sys.stderr)
        for error in errors:
            print(f"  {error}", file=sys.stderr)
        return 1

    print(
        f"Immutable reference check passed: {len(workflows)} workflow(s), "
        f"{len(list((ROOT / 'docker').glob('**/Dockerfile')))} Dockerfile(s), and production Compose."
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
