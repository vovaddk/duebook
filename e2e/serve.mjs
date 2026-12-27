/**
 * The application for the browser tests: a fresh SQLite database with the demo data, served by
 * PHP's own server. Settings come from here, so a local .env does not change the result.
 */
import { execFileSync, spawn } from 'node:child_process';
import { closeSync, mkdirSync, openSync, rmSync } from 'node:fs';
import { resolve } from 'node:path';
import process from 'node:process';

const port = process.env.E2E_PORT ?? '4317';
const folder = resolve('storage/framework/testing/e2e', port);
const database = resolve(folder, 'database.sqlite');

const env = {
    ...process.env,
    APP_ENV: 'e2e',
    APP_KEY: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
    // With debugging off, errors look the way they do for real people.
    APP_DEBUG: 'false',
    APP_URL: `http://127.0.0.1:${port}`,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: database,
    BCRYPT_ROUNDS: '4',
    SESSION_DRIVER: 'database',
    CACHE_STORE: 'database',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'array',
    LOG_CHANNEL: 'stderr',
    LOG_LEVEL: 'warning',
};

mkdirSync(folder, { recursive: true });

for (const suffix of ['', '-wal', '-shm', '-journal']) {
    rmSync(database + suffix, { force: true });
}

closeSync(openSync(database, 'w'));
execFileSync('php', ['artisan', 'migrate', '--seed', '--force'], { env, stdio: ['ignore', 'ignore', 'inherit'] });

const router = resolve('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
const server = spawn('php', ['-S', `127.0.0.1:${port}`, router], {
    env,
    cwd: 'public',
    // PHP's server logs every request; only what the application reports is of interest.
    stdio: ['ignore', 'ignore', process.env.E2E_VERBOSE ? 'inherit' : 'ignore'],
});

server.on('exit', (code) => process.exit(code ?? 1));
process.on('SIGTERM', () => server.kill());
process.on('SIGINT', () => server.kill());
