import { execFileSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import type { Browser, BrowserContext, Page } from '@playwright/test';
import { Matrix } from './matrix';
import { Privacy } from './privacy';

type Clip = { pages: Page[]; caption: string; from: number; to: number };

export class Studio {
    static readonly MEDIA = 'site/media';
    private static readonly WALL = '0xBF311C';
    private readonly browser: Browser;
    private readonly footage: string;
    private readonly contexts: BrowserContext[] = [];
    private readonly born = new Map<Page, number>();
    private readonly clips: Clip[] = [];

    constructor(browser: Browser, footage: string) {
        this.browser = browser;
        this.footage = footage;
        mkdirSync(Studio.MEDIA, { recursive: true });
    }

    async page(width: number, height: number, scale = 1): Promise<Page> {
        const context = await this.browser.newContext({ viewport: { width, height }, deviceScaleFactor: scale });
        this.contexts.push(context);

        return context.newPage();
    }

    async filmed(width: number, height: number): Promise<Page> {
        const size = { width, height };
        const context = await this.browser.newContext({ viewport: size, recordVideo: { dir: this.footage, size } });
        this.contexts.push(context);
        const page = await context.newPage();
        this.born.set(page, Date.now());

        return page;
    }

    async still(page: Page, name: string): Promise<void> {
        await new Privacy(page).check();
        for (const theme of Matrix.THEMES) {
            await page.emulateMedia({ colorScheme: theme, reducedMotion: 'reduce' });
            await page.screenshot({ path: join(Studio.MEDIA, `${name}-${theme}.webp`), type: 'webp', quality: 70 });
        }
        await page.emulateMedia({ colorScheme: 'light', reducedMotion: 'no-preference' });
    }

    async film(caption: string, pages: Page[], action: () => Promise<void>): Promise<void> {
        const from = Date.now();
        await action();
        const to = Date.now();
        for (const page of pages) {
            await new Privacy(page).check();
        }
        this.clips.push({ pages, caption, from, to });
    }

    async cut(): Promise<number> {
        const videos = await Promise.all([...this.born.keys()].map((page) => page.video()?.path() ?? ''));
        await this.close();

        const pages = [...this.born.keys()];
        const parts: string[] = [];
        for (const [index, clip] of this.clips.entries()) {
            const length = (clip.to - clip.from) / 1000;
            const takes = clip.pages.map((page, side) => {
                const start = (clip.from - (this.born.get(page) ?? 0)) / 1000;
                parts.push(`[${pages.indexOf(page)}:v]trim=start=${start}:duration=${length},setpts=PTS-STARTPTS,fps=25,setsar=1[take${index}_${side}]`);

                return `[take${index}_${side}]`;
            });
            if (takes.length === 1) {
                parts.push(`${takes[0]}null[clip${index}]`);
            } else {
                parts.push(`color=c=${Studio.WALL}:s=1280x800:r=25:d=${length},setsar=1[wall${index}]`);
                parts.push(`[wall${index}]${takes[0]}overlay=166:0:eof_action=repeat[half${index}]`);
                parts.push(`[half${index}]${takes[1]}overlay=724:0:eof_action=repeat[clip${index}]`);
            }
        }
        parts.push(`${this.clips.map((_, index) => `[clip${index}]`).join('')}concat=n=${this.clips.length}:v=1:a=0,format=yuv420p[film]`);

        const film = join(Studio.MEDIA, 'table.mp4');
        execFileSync('ffmpeg', ['-y', '-loglevel', 'error', ...videos.flatMap((video) => ['-i', video]), '-filter_complex', parts.join(';'), '-map', '[film]', '-c:v', 'libx264', '-crf', '24', '-preset', 'slow', '-map_metadata', '-1', '-movflags', '+faststart', film], { stdio: 'inherit' });
        execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-sseof', '-0.5', '-i', film, '-frames:v', '1', '-q:v', '4', '-map_metadata', '-1', join(Studio.MEDIA, 'cover.jpg')], { stdio: 'inherit' });
        this.caption();

        return Number(execFileSync('ffprobe', ['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', film], { encoding: 'utf8' }));
    }

    async close(): Promise<void> {
        await Promise.all(this.contexts.map((context) => context.close()));
    }

    private caption(): void {
        let clock = 0;
        const cues = this.clips.map((clip) => {
            const start = clock;
            clock += (clip.to - clip.from) / 1000;

            return `${this.stamp(start)} --> ${this.stamp(clock)}\n${clip.caption}\n`;
        });
        writeFileSync(join(Studio.MEDIA, 'table.vtt'), `WEBVTT\n\n${cues.join('\n')}`);
    }

    private stamp(seconds: number): string {
        return new Date(Math.round(seconds * 1000)).toISOString().slice(11, 23);
    }
}
