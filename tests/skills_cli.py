"""Exercise the pinned skills CLI against disposable local applications."""

import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile


SKILL = "laravel-ddd-solid"
TARGETS = {"codex": ".agents", "cursor": ".agents", "claude-code": ".claude"}
PROJECT = {"composer.json": b"{}\n", ".laravel-ddd-solid": b"strict\n"}


def snapshot(root):
    if root.is_symlink() or not root.is_dir():
        raise ValueError(f"Invalid package directory {root}")
    result = {}
    for path in root.rglob("*"):
        if path.is_symlink():
            raise ValueError(f"Unexpected symlink {path}")
        if not path.is_dir():
            if not path.is_file():
                raise ValueError(f"Unexpected package entry {path}")
            result[path.relative_to(root).as_posix()] = path.read_bytes()
    return result


def _content_hash(files):
    """skills@1.10.1 hashes sorted paths, lengths and LF-normalized text."""
    digest = hashlib.sha256()
    for name, content in sorted(files.items()):
        if b"\0" not in content:
            content = content.replace(b"\r\n", b"\n")
        digest.update(f"{name}\0{len(content)}\0".encode())
        digest.update(content)
    return digest.hexdigest()


def _check_replacement(install, destination, checkout, expected):
    package = checkout / "skills" / SKILL
    shutil.copytree(destination, package)
    original_lock = install(checkout, expected)

    # A noninteractive re-add replaces local edits and removes untracked files.
    (destination / "SKILL.md").write_bytes(b"local edit")
    (destination / "extra.md").write_bytes(b"local addition")
    updated = expected["SKILL.md"] + b"\nUpdated release.\n"
    (package / "SKILL.md").write_bytes(updated)
    install(checkout, {**expected, "SKILL.md": updated})

    (package / "SKILL.md").write_bytes(expected["SKILL.md"])
    if install(checkout, expected) != original_lock:
        raise ValueError("Rollback did not restore the original lockfile")


def _check_agent(executable, source, expected, agent, base):
    home = base / "home"
    app = base / "test app"
    home.mkdir()
    app.mkdir()
    for name, data in PROJECT.items():
        (app / name).write_bytes(data)
    env = {
        "PATH": os.environ["PATH"], "HOME": str(home), "SKILLS_NO_CONFIG": "1",
        "DISABLE_TELEMETRY": "1", "DO_NOT_TRACK": "1", "CI": "1", "NO_COLOR": "1",
    }

    def run(*args):
        return subprocess.check_output(
            args, cwd=app, env=env, stdin=subprocess.DEVNULL, stderr=subprocess.PIPE, timeout=30,
        )

    listing = run(executable, "add", source, "--list").decode()
    lines = {line.strip(" │|") for line in listing.splitlines()}
    if "Found 1 skill" not in listing or SKILL not in lines:
        raise ValueError("CLI did not discover exactly the packaged skill")
    if snapshot(app) != PROJECT or snapshot(home):
        raise ValueError("CLI discovery wrote unexpected files")

    destination = f"{TARGETS[agent]}/skills/{SKILL}"

    def install(checkout, files):
        run(executable, "add", checkout, "--skill", SKILL, "--agent", agent, "--copy", "-y")
        actual = snapshot(app)
        lock = actual.pop("skills-lock.json")
        entry = {
            "source": os.path.relpath(checkout, app), "sourceType": "local",
            "installMode": "copy", "computedHash": _content_hash(files),
        }
        if json.loads(lock) != {"version": 2, "skills": {SKILL: entry}}:
            raise ValueError(f"{agent}: unexpected skills-lock.json")
        installed = {f"{destination}/{name}": data for name, data in files.items()}
        if actual != {**PROJECT, **installed} or snapshot(home):
            raise ValueError(f"{agent}: unexpected CLI files or contents")
        if run("php", f"{destination}/scripts/level.php", "show") != b"strict (project)\n":
            raise ValueError(f"{agent}: installed helper missed the project policy")
        return lock

    install(source, expected)
    if agent == "codex":
        _check_replacement(install, app / destination, base / "local checkout", expected)


def check_cli(executable: Path, source: Path, expected: dict[str, bytes]) -> None:
    if not executable.is_absolute():
        raise ValueError("Provide the absolute path to the pinned skills executable")
    for agent in TARGETS:
        with tempfile.TemporaryDirectory() as base:
            _check_agent(executable, source.resolve(), expected, agent, Path(base).resolve())
