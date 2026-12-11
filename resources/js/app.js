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
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let activeIndex = 0;
    let hasFocus = slider.matches(':focus-within');
    let timer;

    function scheduleSlide() {
        window.clearTimeout(timer);
        const rotating = !reducedMotion.matches && !hasFocus && !document.hidden;
        slideGroup.setAttribute('aria-live', rotating ? 'off' : 'polite');

        if (rotating) {
            timer = window.setTimeout(() => showSlide(activeIndex + 1), 30_000);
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
    slider.addEventListener('focusin', (event) => {
        if (slider.contains(event.relatedTarget)) return;

        hasFocus = true;
        scheduleSlide();
    });
    slider.addEventListener('focusout', (event) => {
        if (slider.contains(event.relatedTarget)) return;

        hasFocus = false;
        scheduleSlide();
    });
    reducedMotion.addEventListener('change', scheduleSlide);
    document.addEventListener('visibilitychange', scheduleSlide);

    controls.hidden = false;
    scheduleSlide();
}

const productGallery = document.querySelector('[data-product-gallery]');

if (productGallery) {
    const mainImage = productGallery.querySelector('[data-product-main-image]');
    const thumbnails = productGallery.querySelectorAll('[data-product-thumbnail]');

    thumbnails.forEach((thumbnail) => thumbnail.addEventListener('click', (event) => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        mainImage.src = thumbnail.href;
        mainImage.alt = thumbnail.querySelector('img').alt;
        productGallery.querySelector('[aria-current]')?.removeAttribute('aria-current');
        thumbnail.setAttribute('aria-current', 'true');
    }));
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
