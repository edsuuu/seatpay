import { type ChildProcess, execFileSync, spawn } from 'node:child_process';
import { rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { Environment } from './environment.ts';

class TestServer {
    private readonly environment: Environment;
    private process?: ChildProcess;

    constructor(port: string) {
        this.environment = new Environment(port);
    }

    run(): void {
        for (const signal of ['SIGINT', 'SIGTERM'] as const) {
            process.on(signal, () => this.stop(0));
        }

        try {
            writeFileSync(this.environment.database, '');
            if (process.env.E2E_NIGHT === undefined) {
                this.artisan('migrate:fresh', '--force', '--seed');
            } else {
                this.artisan('migrate:fresh', '--force');
                this.artisan('seatpay:demo', '--night');
            }
            this.process = spawn('php', ['-S', `127.0.0.1:${this.environment.port}`, '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], {
                cwd: join(this.environment.root, 'public'),
                env: this.environment.variables(),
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
        execFileSync('php', ['artisan', ...command], { cwd: this.environment.root, env: this.environment.variables(), stdio: 'inherit' });
    }

    private stop(exitCode: number): void {
        this.stopWorkers();
        for (const suffix of ['', '-wal', '-shm']) {
            rmSync(this.environment.database + suffix, { force: true });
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
