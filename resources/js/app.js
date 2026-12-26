class ConnectionBanner {
    constructor(banner) {
        this.banner = banner;
        window.addEventListener('offline', () => this.show('offline'));
        window.addEventListener('online', () => this.hide('offline'));
        document.addEventListener('submit', () => this.clearRefusals(), true);
        document.addEventListener('click', () => this.clearRefusals(), true);
        window.Livewire.interceptRequest(({ onSuccess, onFailure, onError }) => {
            onSuccess(() => this.hide('offline'));
            onFailure(() => this.show('offline'));
            onError(({ response, preventDefault }) => {
                preventDefault();
                this.show({ 419: 'expired', 429: 'throttled' }[response.status] ?? 'failed');
            });
        });
        if (!navigator.onLine) {
            this.show('offline');
        }
    }

    show(state) {
        this.banner.querySelector(`[data-state="${state}"]`).hidden = false;
    }

    hide(state) {
        this.banner.querySelector(`[data-state="${state}"]`).hidden = true;
    }

    clearRefusals() {
        ['expired', 'throttled', 'failed'].forEach((state) => this.hide(state));
    }
}

class Focus {
    constructor() {
        window.Livewire.on('focus-on', ({ target }) => this.move(target));
    }

    move(target, attempts = 40) {
        const element = document.querySelector(`[data-focus="${target}"]`);
        if (element !== null) {
            element.focus();
        } else if (attempts > 0) {
            setTimeout(() => this.move(target, attempts - 1), 50);
        }
    }
}

class Menu {
    constructor() {
        this.unfolded = window.matchMedia('(min-width: 768px)');
        this.unfolded.addEventListener('change', () => this.fold());
        this.fold();
        document.addEventListener('toggle', (event) => {
            if (event.target.matches('.menu')) {
                this.fold();
            }
        }, true);
        window.Livewire.on('line-added', ({ id }) => {
            document.getElementById(`dish-${id}`).open = false;
        });
        window.Livewire.on('order-sent', () => {
            this.element().open = this.unfolded.matches;
        });
    }

    element() {
        return document.querySelector('.menu') ?? document.createElement('details');
    }

    fold() {
        const menu = this.element();
        menu.open = menu.open || this.unfolded.matches;
        menu.querySelector('summary')?.setAttribute('tabindex', this.unfolded.matches ? '-1' : '0');
    }
}

class CopyButton {
    constructor() {
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-copy]');
            if (button !== null) {
                this.copy(button);
            }
        });
    }

    async copy(button) {
        const field = document.getElementById(button.dataset.copy);
        field.select();
        try {
            await navigator.clipboard.writeText(field.value);
            button.querySelector('[data-label]').textContent = 'Copiado';
        } catch (error) {
            console.warn('[WARN] clipboard refused, the code stays selected', error);
            button.querySelector('[data-label]').textContent = 'Copie o código marcado';
        }
    }
}

class PrintButton {
    constructor() {
        document.addEventListener('click', (event) => {
            if (event.target.closest('[data-print]') !== null) {
                window.print();
            }
        });
    }
}

document.addEventListener('livewire:init', () => {
    new ConnectionBanner(document.querySelector('.connection'));
    new Focus();
    new Menu();
    new CopyButton();
    new PrintButton();
});
