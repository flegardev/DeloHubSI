#!/usr/bin/env python3
"""Dependency-free structural and Laravel-route validation for the OpenAPI contract."""

from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path
from typing import Any


HTTP_METHODS = {"delete", "get", "head", "options", "patch", "post", "put", "trace"}
PATH_PARAMETER = re.compile(r"\{[^{}]+\}")


def fail(message: str) -> None:
    print(f"openapi: {message}", file=sys.stderr)


def normalize_path(path: str) -> str:
    path = re.sub(r"^/?api/v1", "", path)
    path = "/" + path.lstrip("/")
    return PATH_PARAMETER.sub("{}", path)


def resolve_reference(document: dict[str, Any], reference: str) -> Any:
    if not reference.startswith("#/"):
        raise ValueError(f"external references are not allowed: {reference}")

    current: Any = document
    for raw_part in reference[2:].split("/"):
        part = raw_part.replace("~1", "/").replace("~0", "~")
        if not isinstance(current, dict) or part not in current:
            raise ValueError(f"unresolved reference: {reference}")
        current = current[part]

    return current


def walk_references(value: Any, document: dict[str, Any]) -> None:
    if isinstance(value, dict):
        reference = value.get("$ref")
        if isinstance(reference, str):
            resolve_reference(document, reference)
        for child in value.values():
            walk_references(child, document)
    elif isinstance(value, list):
        for child in value:
            walk_references(child, document)


def load_json(source: str) -> Any:
    if source == "-":
        return json.load(sys.stdin)
    with Path(source).open(encoding="utf-8") as handle:
        return json.load(handle)


def collect_spec_operations(document: dict[str, Any], errors: list[str]) -> dict[tuple[str, str], dict[str, Any]]:
    operations: dict[tuple[str, str], dict[str, Any]] = {}
    operation_ids: set[str] = set()
    paths = document.get("paths")

    if not isinstance(paths, dict) or not paths:
        errors.append("paths must be a non-empty object")
        return operations

    for path, path_item in paths.items():
        if not isinstance(path, str) or not path.startswith("/"):
            errors.append(f"invalid path key: {path!r}")
            continue
        if not isinstance(path_item, dict):
            errors.append(f"path item {path} must be an object")
            continue

        for method, operation in path_item.items():
            if method.lower() not in HTTP_METHODS:
                continue
            if not isinstance(operation, dict):
                errors.append(f"{method.upper()} {path} must be an object")
                continue

            key = (method.lower(), normalize_path(path))
            operations[key] = operation
            operation_id = operation.get("operationId")
            if not isinstance(operation_id, str) or not operation_id:
                errors.append(f"{method.upper()} {path} has no operationId")
            elif operation_id in operation_ids:
                errors.append(f"duplicate operationId: {operation_id}")
            else:
                operation_ids.add(operation_id)

            if not isinstance(operation.get("summary"), str) or not operation["summary"].strip():
                errors.append(f"{method.upper()} {path} has no summary")
            if not isinstance(operation.get("tags"), list) or not operation["tags"]:
                errors.append(f"{method.upper()} {path} has no tags")

            responses = operation.get("responses")
            if not isinstance(responses, dict) or not responses:
                errors.append(f"{method.upper()} {path} has no responses")
            elif not any(str(code).startswith(("2", "3")) for code in responses):
                errors.append(f"{method.upper()} {path} has no success response")

            declared = {
                parameter.get("name")
                for parameter in [*path_item.get("parameters", []), *operation.get("parameters", [])]
                if isinstance(parameter, dict) and parameter.get("in") == "path"
            }
            templated = set(re.findall(r"\{([^{}]+)\}", path))
            if declared != templated:
                errors.append(
                    f"{method.upper()} {path} path parameters mismatch: template={sorted(templated)}, "
                    f"declared={sorted(str(item) for item in declared)}"
                )

    return operations


def collect_laravel_routes(routes: Any, errors: list[str]) -> dict[tuple[str, str], dict[str, Any]]:
    collected: dict[tuple[str, str], dict[str, Any]] = {}
    if not isinstance(routes, list):
        errors.append("Laravel routes input must be a JSON array")
        return collected

    for route in routes:
        if not isinstance(route, dict) or not str(route.get("uri", "")).startswith("api/v1"):
            continue
        for method in str(route.get("method", "")).lower().split("|"):
            if method == "head" or method not in HTTP_METHODS:
                continue
            collected[(method, normalize_path(str(route["uri"])))] = route
    return collected


def validate_security(
    operations: dict[tuple[str, str], dict[str, Any]],
    routes: dict[tuple[str, str], dict[str, Any]],
    errors: list[str],
) -> None:
    for key, route in routes.items():
        operation = operations.get(key)
        if operation is None:
            continue
        middleware = [str(item) for item in route.get("middleware", [])]
        requires_auth = any("Authenticate:sanctum" in item for item in middleware)
        role_guarded = any("EnsureUserHasRole" in item for item in middleware)
        throttled = any("ThrottleRequests" in item for item in middleware)
        responses = operation.get("responses", {})
        security = operation.get("security", [])

        if requires_auth and not any("BearerAuth" in item for item in security if isinstance(item, dict)):
            errors.append(f"{key[0].upper()} {key[1]} must declare BearerAuth")
        if not requires_auth and security:
            errors.append(f"{key[0].upper()} {key[1]} is public but declares operation security")
        if requires_auth and "401" not in responses:
            errors.append(f"{key[0].upper()} {key[1]} must document 401")
        if role_guarded and "403" not in responses:
            errors.append(f"{key[0].upper()} {key[1]} must document 403")
        if throttled and "429" not in responses:
            errors.append(f"{key[0].upper()} {key[1]} must document 429")


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--spec", default="docs/openapi.json")
    parser.add_argument(
        "--routes-json",
        help="Laravel route:list --path=api --json file, or - to read it from stdin",
    )
    arguments = parser.parse_args()

    errors: list[str] = []
    try:
        document = load_json(arguments.spec)
    except (OSError, json.JSONDecodeError) as exception:
        fail(f"cannot parse {arguments.spec}: {exception}")
        return 1

    if not isinstance(document, dict):
        fail("document root must be an object")
        return 1
    if not str(document.get("openapi", "")).startswith("3.1."):
        errors.append("openapi must declare a 3.1.x version")
    if document.get("jsonSchemaDialect") != "https://json-schema.org/draft/2020-12/schema":
        errors.append("jsonSchemaDialect must be JSON Schema draft 2020-12")
    if not isinstance(document.get("info"), dict) or not document["info"].get("version"):
        errors.append("info.version is required")
    if not isinstance(document.get("servers"), list) or not document["servers"]:
        errors.append("at least one server is required")

    security_schemes = document.get("components", {}).get("securitySchemes", {})
    bearer = security_schemes.get("BearerAuth", {}) if isinstance(security_schemes, dict) else {}
    if bearer.get("type") != "http" or bearer.get("scheme") != "bearer":
        errors.append("components.securitySchemes.BearerAuth must be an HTTP bearer scheme")

    operations = collect_spec_operations(document, errors)
    try:
        walk_references(document, document)
    except ValueError as exception:
        errors.append(str(exception))

    if arguments.routes_json:
        try:
            routes = collect_laravel_routes(load_json(arguments.routes_json), errors)
        except (OSError, json.JSONDecodeError) as exception:
            errors.append(f"cannot parse Laravel routes: {exception}")
            routes = {}

        spec_keys = set(operations)
        route_keys = set(routes)
        for method, path in sorted(route_keys - spec_keys):
            errors.append(f"missing operation for Laravel route: {method.upper()} {path}")
        for method, path in sorted(spec_keys - route_keys):
            errors.append(f"stale operation without Laravel route: {method.upper()} {path}")
        validate_security(operations, routes, errors)

    if errors:
        for error in errors:
            fail(error)
        return 1

    route_note = " with Laravel route parity" if arguments.routes_json else ""
    print(f"OpenAPI 3.1 contract valid: {len(operations)} operations{route_note}.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
