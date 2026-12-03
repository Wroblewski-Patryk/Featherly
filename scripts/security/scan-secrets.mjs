import { spawnSync } from "node:child_process";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import path from "node:path";

const GITLEAKS_IMAGE =
    "zricethezav/gitleaks:v8.30.1@sha256:c00b6bd0aeb3071cbcb79009cb16a60dd9e0a7c60e2be9ab65d25e6bc8abbb7f";
const scriptDirectory = path.dirname(fileURLToPath(import.meta.url));
const repositoryRoot = path.resolve(scriptDirectory, "..", "..");
const configPath = path.join(repositoryRoot, ".gitleaks.toml");
const fixturePath = path.join(
    repositoryRoot,
    "tests",
    "Fixtures",
    "Security",
    "secret-scanner",
    "allowed.env",
);

const mode = process.argv[2] ?? "all";
const supportedModes = new Set(["all", "tree", "history", "self-test"]);

if (!supportedModes.has(mode)) {
    console.error(`Unknown scan mode: ${mode}`);
    process.exit(2);
}

const localGitleaks =
    spawnSync("gitleaks", ["version"], {
        cwd: repositoryRoot,
        stdio: "ignore",
        windowsHide: true,
    }).status === 0;

const dockerAvailable =
    spawnSync("docker", ["version"], {
        cwd: repositoryRoot,
        stdio: "ignore",
        windowsHide: true,
    }).status === 0;

if (!localGitleaks && !dockerAvailable) {
    console.error(
        "Gitleaks is unavailable. Install gitleaks or start Docker, then rerun the scan.",
    );
    process.exit(2);
}

function runGitleaks(command, { input, quiet = false } = {}) {
    const commonArguments = [
        "--redact=100",
        "--no-banner",
        "--no-color",
        "--log-level",
        "warn",
        "--config",
        localGitleaks ? configPath : "/repo/.gitleaks.toml",
    ];
    const source =
        command === "stdin" ? [] : [localGitleaks ? repositoryRoot : "/repo"];
    const stdio = quiet
        ? ["pipe", "pipe", "pipe"]
        : ["inherit", "inherit", "inherit"];

    if (localGitleaks) {
        return spawnSync("gitleaks", [command, ...commonArguments, ...source], {
            cwd: repositoryRoot,
            input,
            stdio,
            windowsHide: true,
        }).status;
    }

    return spawnSync(
        "docker",
        [
            "run",
            "--rm",
            "--mount",
            `type=bind,source=${repositoryRoot},target=/repo`,
            "--workdir",
            "/repo",
            "-i",
            GITLEAKS_IMAGE,
            command,
            ...commonArguments,
            ...source,
        ],
        {
            cwd: repositoryRoot,
            input,
            stdio,
            windowsHide: true,
        },
    ).status;
}

function requireCleanScan(command, label) {
    const status = runGitleaks(command);

    if (status !== 0) {
        console.error(
            `Secret scan failed for ${label}. Findings above are fully redacted; remove the credential and rotate it before retrying.`,
        );
        process.exit(status ?? 2);
    }

    console.log(`Secret scan passed: ${label}.`);
}

function runSelfTest() {
    const allowedFixture = readFileSync(fixturePath);
    const generatedRejectedFixture = Buffer.from(
        ["MAIL", "_PASSWORD=", "fixture-", "A1b2C3d4E5f6G7h8"].join(""),
    );
    const allowedStatus = runGitleaks("stdin", {
        input: allowedFixture,
        quiet: true,
    });
    const rejectedStatus = runGitleaks("stdin", {
        input: generatedRejectedFixture,
        quiet: true,
    });

    if (allowedStatus !== 0 || rejectedStatus !== 1) {
        console.error(
            "Secret scanner self-test failed: placeholders must pass and a generated credential-shaped fixture must be rejected.",
        );
        process.exit(1);
    }

    console.log("Secret scanner self-test passed.");
}

if (mode === "self-test") {
    runSelfTest();
} else {
    if (mode === "all" || mode === "tree") {
        requireCleanScan("dir", "current working tree");
    }

    if (mode === "all" || mode === "history") {
        requireCleanScan("git", "complete Git history");
    }
}
