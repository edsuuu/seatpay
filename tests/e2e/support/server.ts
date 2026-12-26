import { type ChildProcess, execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

class TestServer {
    private readonly root = fileURLToPath(new URL('../../../', import.meta.url));
    private readonly appKey = `base64:${randomBytes(32).toString('base64')}`;
    private readonly port: string;
    private readonly database: string;
    private process?: ChildProcess;

    constructor(port: string) {
        this.port = port;
        this.database = join(this.root, `storage/framework/testing/e2e-${port}.sqlite`);
    }

    run(): void {
        for (const signal of ['SIGINT', 'SIGTERM'] as const) {
            process.on(signal, () => this.stop(0));
        }

        try {
            writeFileSync(this.database, '');
            this.artisan('migrate:fresh', '--force', '--seed');
            this.process = spawn('php', ['-S', `127.0.0.1:${this.port}`, '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], {
                cwd: join(this.root, 'public'),
                env: this.env(),
                stdio: 'inherit',
                detached: true,
            });
            this.process.on('exit', (code) => this.stop(code ?? 1));
        } catch (error) {
            console.error(error);
            this.stop(1);
        }
    }

    private artisan(...command: string[]): void {
        execFileSync('php', ['artisan', ...command], { cwd: this.root, env: this.env(), stdio: 'inherit' });
    }

    private env(): NodeJS.ProcessEnv {
        return {
            ...process.env,
            APP_ENV: 'testing',
            APP_KEY: this.appKey,
            APP_URL: `http://127.0.0.1:${this.port}`,
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: this.database,
            SESSION_DRIVER: 'file',
            CACHE_STORE: 'file',
            PHP_CLI_SERVER_WORKERS: '4',
        };
    }

    private stop(exitCode: number): void {
        this.stopWorkers();
        for (const suffix of ['', '-wal', '-shm']) {
            rmSync(this.database + suffix, { force: true });
        }
        process.exit(exitCode);
    }

    private stopWorkers(): void {
        const processId = this.process?.pid;
        if (processId === undefined) {
            return;
        }

        try {
            process.kill(-processId, 'SIGTERM');
        } catch (error) {
            console.warn('[WARN] server group already gone', error);
        }
    }
}

new TestServer(process.argv[2]).run();
