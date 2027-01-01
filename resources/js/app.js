const categoryMenu = document.querySelector('[data-category-menu]');
const cartDrawer = document.querySelector('[data-cart-drawer]');
const cartTrigger = document.querySelector('[data-cart-open]');

if (cartDrawer && cartTrigger) {
    const openCart = () => {
        if (!cartDrawer.open) cartDrawer.showModal();
        cartTrigger.setAttribute('aria-expanded', 'true');
    };

    const closeCart = () => {
        if (cartDrawer.open) cartDrawer.close();
    };

    cartTrigger.addEventListener('click', (event) => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        openCart();
    });
    cartDrawer.querySelector('[data-cart-close]')?.addEventListener('click', closeCart);
    cartDrawer.addEventListener('click', (event) => {
        if (event.target === cartDrawer) closeCart();
    });
    cartDrawer.addEventListener('close', () => {
        cartTrigger.setAttribute('aria-expanded', 'false');

        if (window.location.hash === '#cart') {
            window.history.replaceState(window.history.state, '', `${window.location.pathname}${window.location.search}`);
        }
    });

    if (window.location.hash === '#cart') openCart();
}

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
    const pauseButton = controls.querySelector('[data-hero-pause]');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let activeIndex = 0;
    let hasFocus = slider.matches(':focus-within');
    let isPaused = false;
    let timer;

    function scheduleSlide() {
        window.clearTimeout(timer);
        const rotating = !isPaused && !reducedMotion.matches && !hasFocus && !document.hidden;
        slideGroup.setAttribute('aria-live', rotating ? 'off' : 'polite');
        pauseButton.hidden = reducedMotion.matches;

        if (rotating) {
            timer = window.setTimeout(() => showSlide(activeIndex + 1), 5_000);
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

    pauseButton.addEventListener('click', () => {
        isPaused = !isPaused;
        const label = isPaused ? 'Resume automatic slides' : 'Pause automatic slides';
        pauseButton.setAttribute('aria-label', label);
        pauseButton.title = label;
        pauseButton.firstElementChild.textContent = isPaused ? '▶' : 'Ⅱ';
        scheduleSlide();
    });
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
            `Hello${quoteForm.dataset.storeName ? ` ${quoteForm.dataset.storeName}` : ''}, I need a quote.`,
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
        cartDrawer?.close();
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
