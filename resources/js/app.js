const categoryMenu = document.querySelector('[data-category-menu]');

if (categoryMenu) {
    const categoryToggle = categoryMenu.querySelector('summary');

    categoryMenu.addEventListener('pointerenter', (event) => {
        if (event.pointerType === 'mouse') categoryMenu.open = true;
    });
    categoryMenu.addEventListener('pointerleave', (event) => {
        if (event.pointerType === 'mouse' && !categoryMenu.matches(':focus-within')) {
            categoryMenu.open = false;
        }
    });
    categoryMenu.addEventListener('focusout', (event) => {
        if (!categoryMenu.contains(event.relatedTarget)) categoryMenu.open = false;
    });
    categoryMenu.addEventListener('click', (event) => {
        if (event.target.closest('a')) categoryMenu.open = false;
    });
    document.addEventListener('click', (event) => {
        if (!categoryMenu.contains(event.target)) categoryMenu.open = false;
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !categoryMenu.open) return;

        if (categoryMenu.matches(':focus-within')) categoryToggle.focus();
        categoryMenu.open = false;
    });
}

const slider = document.querySelector('[data-hero-slider]');
const controls = slider?.querySelector('[data-hero-controls]');

if (controls) {
    const slides = [...slider.querySelectorAll('[data-hero-slide]')];
    const slideGroup = slider.querySelector('[data-hero-slides]');
    const dots = [...controls.querySelectorAll('[data-hero-go]')];
    const rotationButton = controls.querySelector('[data-hero-toggle]');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let activeIndex = 0;
    let rotating = !reducedMotion.matches;
    let hovering = slider.matches(':hover');
    let timer;

    function scheduleSlide() {
        window.clearTimeout(timer);
        slideGroup.setAttribute('aria-live', rotating ? 'off' : 'polite');
        rotationButton.setAttribute('aria-label', rotating ? 'Pause slideshow' : 'Play slideshow');
        rotationButton.textContent = rotating ? 'Ⅱ' : '▶';

        if (rotating && !hovering && !document.hidden) {
            timer = window.setTimeout(() => showSlide(activeIndex + 1), 6500);
        }
    }

    function showSlide(index) {
        activeIndex = (index + slides.length) % slides.length;

        slides.forEach((slide, slideIndex) => {
            const isActive = slideIndex === activeIndex;
            slide.hidden = !isActive;
            dots[slideIndex].setAttribute('aria-pressed', String(isActive));
        });

        scheduleSlide();
    }

    controls.querySelector('[data-hero-previous]').addEventListener('click', () => showSlide(activeIndex - 1));
    controls.querySelector('[data-hero-next]').addEventListener('click', () => showSlide(activeIndex + 1));
    dots.forEach((dot, index) => dot.addEventListener('click', () => showSlide(index)));
    rotationButton.addEventListener('click', () => {
        rotating = !rotating;
        scheduleSlide();
    });

    slider.addEventListener('mouseenter', () => {
        hovering = true;
        scheduleSlide();
    });
    slider.addEventListener('mouseleave', () => {
        hovering = false;
        scheduleSlide();
    });
    slider.addEventListener('focusin', (event) => {
        if (slider.contains(event.relatedTarget) || event.target === rotationButton) return;

        rotating = false;
        scheduleSlide();
    });
    reducedMotion.addEventListener('change', (event) => {
        if (event.matches) rotating = false;
        scheduleSlide();
    });
    document.addEventListener('visibilitychange', scheduleSlide);

    controls.hidden = false;
    scheduleSlide();
}

const quoteForm = document.querySelector('#quote');

if (quoteForm) {
    const nameInput = quoteForm.querySelector('#name');
    const companyInput = quoteForm.querySelector('#co');
    const categoryInput = quoteForm.querySelector('#cat');
    const itemsInput = quoteForm.querySelector('#need');
    const emailLink = quoteForm.querySelector('#mail');

    function quoteMessage() {
        return [
            'Hello Agilix, I need a quote.',
            `Name: ${nameInput.value}`,
            `Company: ${companyInput.value}`,
            `Category: ${categoryInput.value}`,
            `Items: ${itemsInput.value}`,
        ].join('\n');
    }

    function appendQuoteItems(products) {
        const items = itemsInput.value.trim().split('\n').filter(Boolean);
        const newItems = products.filter((product) => !items.includes(product));
        if (newItems.length) itemsInput.value = [...items, ...newItems].join('\n');
    }

    document.querySelectorAll('[data-quote-product]').forEach((link) => {
        link.addEventListener('click', () => {
            appendQuoteItems([link.dataset.quoteProduct]);
            categoryInput.value = link.dataset.quoteCategory;
        });
    });

    const cartQuoteLink = document.querySelector('[data-quote-cart]');
    cartQuoteLink?.addEventListener('click', () => {
        appendQuoteItems(cartQuoteLink.dataset.quoteCart.split('\n'));
    });

    quoteForm.addEventListener('submit', (event) => {
        event.preventDefault();
        const url = new URL(quoteForm.action);
        url.searchParams.set('text', quoteMessage());
        window.open(url.href, '_blank', 'noopener');
    });

    emailLink.addEventListener('click', (event) => {
        if (!quoteForm.reportValidity()) {
            event.preventDefault();
            return;
        }

        emailLink.href = `mailto:azizkassim8@gmail.com?subject=Quote%20request&body=${encodeURIComponent(quoteMessage())}`;
    });
}
