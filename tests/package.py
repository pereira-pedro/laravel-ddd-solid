"""Validate the installed artifact, including relative links outside the checkout."""

import argparse
import hashlib
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import zipfile

import yaml

from skills_cli import SKILL, check_cli, snapshot


ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / "skills" / SKILL


def require(condition, message):
    if not condition:
        raise ValueError(message)


def check_source(expected):
    require(not SOURCE.parent.is_symlink(), "Invalid skills directory")
    require(snapshot(SOURCE) == expected, "Source does not match the installed manifest")
    license_path = ROOT / "LICENSE"
    require(not license_path.is_symlink() and license_path.read_bytes() == expected["LICENSE"],
            "Repository and skill licenses differ")
    entries = []
    for directory, children, names in os.walk(ROOT):
        children[:] = [name for name in children if name not in {".git", "vendor", "node_modules"}]
        entries.extend(Path(directory) / name for name in names if name.lower() == "skill.md")
    require(entries == [SOURCE / "SKILL.md"], f"Expected exactly one skill, found {entries}")


def validate_links(document, root):
    text = document.read_text(encoding="utf-8")
    for link in re.findall(r"\]\(([^)]+)\)", text):
        if link.startswith("https://"):
            continue
        path, _, anchor = link.partition("#")
        target = (document.parent / path).resolve() if path else document
        require(target.is_relative_to(root) and target.is_file(), f"{document}: invalid link {link}")
        require(not target.is_relative_to(root / "audits"), f"{document}: link to private record {link}")
        if anchor:
            headings = re.findall(r"^#+ (.+)$", target.read_text(encoding="utf-8"), re.MULTILINE)
            slugs = [re.sub(r"[^\w -]", "", title.lower()).replace(" ", "-") for title in headings]
            require(anchor in slugs, f"{document}: missing heading {link}")


def validate_skill(root):
    header = (root / "SKILL.md").read_text(encoding="utf-8").split("---\n", 2)
    require(len(header) == 3 and not header[0] and header[2].strip(), "Invalid skill entrypoint")
    metadata = yaml.safe_load(header[1])
    require(metadata["name"] == root.name == SKILL, "Mismatched skill names")
    require(0 < len(metadata["description"].strip()) <= 1024, "Invalid description")
    require(metadata["license"] == "MIT" and (root / "LICENSE").is_file(), "Missing license")
    interface = yaml.safe_load((root / "agents/openai.yaml").read_text(encoding="utf-8"))["interface"]
    require(f"${SKILL}" in interface["default_prompt"], "Mismatched Codex invocation")
    for document in root.rglob("*.md"):
        validate_links(document, root)


def project(base, arm):
    output = subprocess.check_output(
        ["php", "tests/evaluations/runner.php", "prepare", "inventory", "a", "strict", arm],
        cwd=ROOT, env={**os.environ, "TMPDIR": base}, text=True,
    )
    path = Path(output.strip()).resolve()
    require(path.parent == Path(base).resolve(), "Unexpected temporary directory")
    return path


def check_installer(base, reference):
    source = Path(base) / "pinned checkout"
    skill = source / "skills" / SKILL
    shutil.copytree(reference, skill)
    (source / "scripts").mkdir()
    for script in ("install.php", "package.php"):
        shutil.copy(ROOT / "scripts" / script, source / "scripts")
    (skill / "references/.env").write_text("TEST_MARKER")
    (skill / "examples/extra.php").write_text("TEST_MARKER")
    app = Path(base) / "test app"
    app.mkdir()

    def install(parent, expected):
        run = subprocess.run(
            ["php", source / "scripts/install.php", parent], cwd=app, capture_output=True,
        )
        require(run.returncode == expected, f"Unexpected installation status for {parent}")

    install(".agents/skills", 1)
    (app / "composer.json").write_text("{}")
    (app / ".laravel-ddd-solid").write_text("balanced")
    install("../skills", 1)
    expected = snapshot(reference)
    for parent in (".claude/skills", ".agents/skills", ".cursor/skills", ".ai/skills"):
        install(parent, 0)
        destination = app / parent / SKILL
        require(snapshot(destination) == expected, "Unexpected files or bytes in installation")
        entry = destination / "SKILL.md"
        entry.write_text("local edits")
        install(parent, 1)
        require(entry.read_text() == "local edits", "Installer overwrote a local change")
    require((app / ".laravel-ddd-solid").read_text() == "balanced", "Installer changed policy")

    (app / ".agents").rename(app / ".previous")
    (app / ".agents").symlink_to(base)
    install(".agents/skills", 1)
    require(not (Path(base) / "skills").exists(), "Followed a destination symlink")
    (app / ".agents").unlink()
    skill.parent.rename(source / "original")
    skill.parent.symlink_to(source / "original")
    install(".agents/skills", 1)
    skill.parent.unlink()
    (source / "original").rename(skill.parent)
    (skill / "SKILL.md").unlink()
    install(".agents/skills", 1)
    (skill / "SKILL.md").symlink_to(reference / "SKILL.md")
    install(".agents/skills", 1)
    require(not (app / ".agents/skills" / SKILL).exists(), "Partial skill exposed")
    require(not list(app.glob(".laravel-ddd-solid-install-*")), "Staging directory leaked")


def write_archive(output, expected):
    def git(*args):
        return subprocess.check_output(["git", *args], cwd=ROOT)

    require(not output.resolve().is_relative_to(ROOT), "Choose a new directory outside the checkout")
    require(not git("status", "--porcelain"), "Build archives from a clean checkout")
    revision = git("rev-parse", "HEAD").decode("ascii").strip()
    prefix = SOURCE.relative_to(ROOT).as_posix() + "/"
    names = git("ls-tree", "-r", "--name-only", "-z", revision, "--", prefix).split(b"\0")
    committed = {
        name.decode().removeprefix(prefix): git("show", revision + ":" + name.decode())
        for name in names if name
    }
    require(committed == expected, "Package differs from the committed revision")
    output.mkdir(mode=0o700)
    archive = output / f"{SKILL}.zip"
    with zipfile.ZipFile(archive, "x") as package:
        for name, content in sorted(expected.items()):
            entry = zipfile.ZipInfo(f"{SKILL}/{name}")
            entry.create_system = 3
            entry.external_attr = 0o100644 << 16
            package.writestr(entry, content)
    with tempfile.TemporaryDirectory() as app, zipfile.ZipFile(archive) as package:
        require(package.namelist() == [f"{SKILL}/{name}" for name in sorted(expected)],
                "Unexpected archive entries")
        package.extractall(app)
        require(snapshot(Path(app) / SKILL) == expected, "Archive round trip changed the package")
    checksum = hashlib.sha256(archive.read_bytes()).hexdigest()
    (output / "REVISION").write_text(revision + "\n", encoding="ascii")
    (output / "SHA256SUMS").write_text(f"{checksum}  {archive.name}\n", encoding="ascii")
    print(f"Verified {archive.name} at {revision}, SHA-256 {checksum}")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--skills-cli", type=Path, help="Test a trusted local Skills CLI executable")
    parser.add_argument("--archive-dir", type=Path, help="Create a verified ZIP in a new directory")
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as base:
        baseline = project(base, "baseline")
        trial = project(base, "skill")
        require(not (baseline / ".agents").exists(), "Baseline contains the skill")
        for name in ("composer.json", "request.md", ".laravel-ddd-solid"):
            require((trial / name).read_bytes() == (baseline / name).read_bytes(), f"Mismatch in {name}")
        reference = trial / ".agents/skills" / SKILL
        expected = snapshot(reference)
        check_source(expected)
        validate_skill(reference)
        check_installer(base, reference)
        result = subprocess.check_output(
            ["php", f".agents/skills/{SKILL}/scripts/level.php", "show"], cwd=trial, text=True,
        )
        require(result == "strict (project)\n", "Installed helper did not find the app policy")

    for pattern in ("*.md", "docs/**/*.md", "tests/*.md", "tests/*/*.md"):
        for document in ROOT.glob(pattern):
            validate_links(document, ROOT)
    if args.skills_cli:
        check_cli(args.skills_cli.resolve(strict=True), ROOT, expected)
    if args.archive_dir:
        write_archive(args.archive_dir, expected)
    print("Validated the installed skill, project policy, paired prompts and local links.")


if __name__ == "__main__":
    main()
