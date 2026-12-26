class Tear {
    constructor(hero) {
        this.hero = hero;
        this.pauseButton = hero.querySelector('[data-tear="pause"]');
        this.pauseButton.addEventListener('click', () => this.toggle());
        hero.querySelector('[data-tear="replay"]').addEventListener('click', () => this.play());
        ['wheel', 'touchmove', 'keydown'].forEach((type) => document.addEventListener(type, (event) => this.stop(event), { passive: true }));
        hero.querySelector('.controls').hidden = false;
        this.pauseButton.disabled = true;
        this.play();
    }

    async play() {
        this.hero.classList.remove('is-playing');
        this.hero.getBoundingClientRect();
        this.hero.classList.add('is-playing');
        this.animations = this.hero.getAnimations({ subtree: true });
        this.pauseButton.disabled = false;
        this.pauseButton.textContent = 'Pausar o rasgo';
        const current = this.animations;
        await Promise.allSettled(current.map((animation) => animation.finished));
        if (current === this.animations) {
            this.pauseButton.disabled = true;
            this.pauseButton.textContent = 'Pausar o rasgo';
        }
    }

    toggle() {
        const isPaused = this.animations.some((animation) => animation.playState === 'paused');
        this.animations.forEach((animation) => (isPaused ? animation.play() : animation.pause()));
        this.pauseButton.textContent = isPaused ? 'Pausar o rasgo' : 'Continuar o rasgo';
    }

    stop(event) {
        const isOnControls = event.target instanceof Element && event.target.closest('.controls') !== null;
        if (!isOnControls && event.key !== 'Tab') {
            this.animations.forEach((animation) => animation.finish());
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        new Tear(document.querySelector('.hero'));
    }
});
