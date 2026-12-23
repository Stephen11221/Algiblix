<!doctype html>
@php
    $whatsAppUrl = 'https://wa.me/254722929971';
    $pageTitle = $selectedProduct['name'] ?? ($isCatalog ? $activeCategory?->name ?? 'Catalog' : null);
@endphp
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Agilix is a Nairobi technology and office supply store operated by Daromo General Supplies Limited, serving homes, schools, offices, small businesses, institutions, and corporate teams throughout Kenya. Shop a practical selection of computers, laptops, desktops, accessories, printers, scanners, networking equipment, electronics, furniture, stationery, and everyday workplace essentials, with options available for individual purchases, upgrades, bulk orders, and complete office setups. Customers can browse the online catalog by category, compare products, check specifications and descriptions, and request a tailored quote for quantities, delivery, or specific brands and configurations. Visit our shop on the third floor of Iconic Business Plaza on Moi Avenue in Nairobi for knowledgeable assistance and convenient in-store collection. Agilix is committed to helping customers choose dependable equipment at competitive value, whether they need a reliable laptop for study or remote work, hardware for a growing team, a replacement printer, essential cables, office furniture, or a complete range of supplies. From initial needs assessment through product selection and purchasing, our team is available to help you find useful, compatible, and budget-conscious solutions. Our catalog makes it easier to organize a purchase around the right category, while direct WhatsApp support allows customers to ask about stock, compare alternatives, confirm specifications, arrange a quote, or coordinate delivery. Whether you are fitting out a first workspace, restocking classroom or administrative supplies, replacing aging devices, or sourcing technology for a larger organization, Agilix offers a convenient local resource in central Nairobi. Send an inquiry by WhatsApp or email for product availability, pricing, bulk discounts, and professional guidance, and discover straightforward technology and office solutions designed around the needs of modern Kenyan homes and workplaces.">
    <meta name="theme-color" content="#151824">
    <title>{{ $pageTitle ? $pageTitle.' | Agilix' : 'Agilix | Tech and office supplies in Nairobi' }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <div class="announcement">
        <div class="shell announcement__inner">
            <a href="#visit">Iconic Business Plaza · Moi Avenue, Nairobi</a>
            <a href="tel:+254711983355">+254 711 983 355</a>
        </div>
    </div>
    <header class="site-header">
        <div class="shell header-main">
            <a class="brand" href="{{ route('home') }}">
                <span class="brand__mark" aria-hidden="true"><i></i><i></i><i></i></span>
                <span>agilix<span class="brand__dot">.</span></span>
            </a>
            <form class="search" action="{{ route('catalog') }}" role="search">
                <label class="sr-only" for="storefront-search">Search products</label>
                <input id="storefront-search" name="q" type="search" value="{{ $search }}" placeholder="Search the catalog" maxlength="120">
                <button type="submit">Search</button>
            </form>
            <div class="header-actions">
                <a class="button button--outline header-quote" href="#quote" aria-label="Request a quote">
                    <span class="header-quote__full">Request a quote</span><span class="header-quote__short">Quote</span><span aria-hidden="true">↗</span>
                </a>
                <a class="button button--dark" href="{{ route('admin.login') }}" aria-label="Admin login">Login</a>
            </div>
        </div>
        <nav class="shell site-nav" aria-label="Main navigation">
            <a href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif>Home</a>
            <details class="category-menu" data-category-menu>
                <summary>Categories <span aria-hidden="true"></span></summary>
                <div class="category-menu__panel">
                    @if ($categories->isNotEmpty())
                        <ul class="category-menu__list">
                            @foreach ($categories as $category)
                                <li>
                                    <a href="{{ route('catalog', ['category' => $category->slug]) }}" @if ($isCatalog && $category->slug === $selectedCategory) aria-current="page" @endif>
                                        {{ $category->name }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <a class="category-menu__all" href="{{ route('home') }}#categories">View all categories <span aria-hidden="true">→</span></a>
                </div>
            </details>
            <a href="{{ route('home') }}#featured">Promoted products</a>
            <a href="{{ route('catalog') }}" @if ($isCatalog) aria-current="page" @endif>All products</a>
            <a class="site-nav__contact" href="#visit">Visit us</a>
            <a class="site-nav__cart" href="#cart">Cart ({{ $cartItems->sum('quantity') }})</a>
        </nav>
    </header>

    <main id="main">
        @if ($selectedProduct)
            @include('partials.product-detail', ['product' => $selectedProduct])
        @elseif ($isCatalog)
            <section class="catalog shell" aria-labelledby="catalog-title">
                <div class="catalog-heading">
                    <a class="text-link" href="{{ route('home') }}">← Home</a>
                    <h1 id="catalog-title">{{ $activeCategory?->name ?? 'All products' }}</h1>
                    @if ($search !== '')
                        <p>Search results for “{{ $search }}”</p>
                    @endif
                </div>
                <nav class="catalog-filters" aria-label="Filter by category">
                    <a href="{{ route('catalog', $search !== '' ? ['q' => $search] : []) }}" @if ($selectedCategory === '') aria-current="page" @endif>All products</a>
                    @foreach ($categories as $category)
                        <a href="{{ route('catalog', array_filter(['category' => $category->slug, 'q' => $search], fn ($value) => $value !== '')) }}" @if ($selectedCategory === $category->slug) aria-current="page" @endif>{{ $category->name }}</a>
                    @endforeach
                </nav>
                <div class="product-grid">
                    @forelse ($catalogProducts as $product)
                        @include('partials.product-card', ['product' => $product])
                    @empty
                        <p class="empty-state">No products match your selection. <a href="{{ route('catalog') }}">View all products</a> or <a href="#quote">ask for a quote</a>.</p>
                    @endforelse
                </div>
                @if ($catalogProducts->hasPages())
                    <nav class="pagination" aria-label="Catalog pages">
                        @if ($catalogProducts->previousPageUrl())
                            <a class="button button--outline" href="{{ $catalogProducts->previousPageUrl() }}">← Previous</a>
                        @endif
                        <span>Page {{ $catalogProducts->currentPage() }} of {{ $catalogProducts->lastPage() }}</span>
                        @if ($catalogProducts->nextPageUrl())
                            <a class="button button--outline" href="{{ $catalogProducts->nextPageUrl() }}">Next →</a>
                        @endif
                    </nav>
                @endif
            </section>
        @else
            @php
                $heroSlides = $slides->isNotEmpty() ? $slides : collect([[
                    'eyebrow' => 'Tech and office supplies',
                    'title' => 'Equip your everyday.',
                    'description' => 'Find computers, electronics and office supplies for your home or business in Nairobi.',
                    'buttonText' => 'Browse products',
                    'buttonUrl' => route('catalog'),
                    'image' => null,
                ]]);
            @endphp
            <section class="hero shell" data-hero-slider aria-label="Homepage highlights" @if ($heroSlides->count() > 1) aria-roledescription="carousel" @endif>
                <div class="hero__frame">
                    <div class="hero__slides" data-hero-slides aria-live="off">
                        @foreach ($heroSlides as $slide)
                            <div class="hero-slide" data-hero-slide @if (! $loop->first) hidden @endif
                                @if ($heroSlides->count() > 1) role="group" aria-roledescription="slide" aria-label="{{ $loop->iteration }} of {{ $loop->count }}" @endif>
                                <div class="hero__copy">
                                    <p class="eyebrow">{{ $slide['eyebrow'] }}</p>
                                    <h1>{{ $slide['title'] }}</h1>
                                    @if ($slide['description'])
                                        <p class="hero__description">{{ $slide['description'] }}</p>
                                    @endif
                                    <a class="button button--amber" href="{{ $slide['buttonUrl'] }}">{{ $slide['buttonText'] }} <span aria-hidden="true">→</span></a>
                                </div>
                                @if ($slide['image'])
                                    <div class="hero__visual">
                                        <img src="{{ $slide['image'] }}" alt="" @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @if ($heroSlides->count() > 1)
                        <div class="hero-controls" data-hero-controls hidden>
                            <button type="button" data-hero-previous aria-label="Previous slide">←</button>
                            @foreach ($heroSlides as $slide)
                                <button class="hero-controls__dot" type="button" data-hero-go="{{ $loop->index }}" aria-label="Show slide {{ $loop->iteration }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"><span></span></button>
                            @endforeach
                            <button type="button" data-hero-next aria-label="Next slide">→</button>
                        </div>
                    @endif
                </div>
            </section>

            <section class="home-section shell" id="categories" aria-labelledby="categories-title">
                <div class="section-heading" id="products">
                    <h2 id="categories-title">Shop by category</h2>
                    <a class="text-link" href="{{ route('catalog') }}">All products <span aria-hidden="true">↗</span></a>
                </div>
                <div class="category-grid">
                    @forelse ($categories as $category)
                        <a class="category-card" id="category-{{ $category->slug }}" href="{{ route('catalog', ['category' => $category->slug]) }}">
                            <span class="category-card__content">
                                <strong>{{ $category->name }}</strong>
                                <small>{{ $category->products_count }} {{ str('product')->plural($category->products_count) }}</small>
                            </span>
                            @if ($category->image)
                                <img src="{{ $category->image }}" alt="" loading="lazy">
                            @endif
                            <span class="category-card__arrow" aria-hidden="true">↗</span>
                        </a>
                    @empty
                        <p class="empty-state">Categories will appear here as the catalog is updated.</p>
                    @endforelse
                </div>
            </section>

            <section class="featured" id="featured" aria-labelledby="featured-title">
                <div class="home-section shell">
                    <div class="section-heading">
                        <h2 id="featured-title">Promoted products</h2>
                        <a class="text-link" href="{{ route('catalog') }}">Browse catalog <span aria-hidden="true">↗</span></a>
                    </div>
                    <div class="product-grid" id="deals">
                        @forelse ($featuredProducts as $product)
                            @include('partials.product-card', ['product' => $product])
                        @empty
                            <p class="empty-state">There are no promoted products right now. <a href="{{ route('catalog') }}">Explore the catalog</a>.</p>
                        @endforelse
                    </div>
                </div>
            </section>

            @if ($newArrivals->isNotEmpty())
                <section class="home-section shell" id="new-arrivals" aria-labelledby="arrivals-title">
                    <div class="section-heading">
                        <h2 id="arrivals-title">New arrivals</h2>
                    </div>
                    <div class="product-grid">
                        @foreach ($newArrivals as $product)
                            @include('partials.product-card', ['product' => $product])
                        @endforeach
                    </div>
                </section>
            @endif
        @endif

        @include('partials.cart', ['cartItems' => $cartItems, 'maxQuantity' => $cartMaxQuantity])

        <section class="contact-section" id="visit" aria-labelledby="visit-title">
            <div class="shell contact-grid">
                <div class="contact-info">
                    <h2 id="visit-title">Visit our Nairobi shop</h2>
                    <address>Iconic Business Plaza, 3rd Floor, Shop T6<br>Moi Avenue, Nairobi</address>
                    <p>Monday to Saturday, 8am to 6pm<br>Sunday closed</p>
                    <p><a href="tel:+254711983355">+254 711 983 355</a><br><a href="mailto:azizkassim8@gmail.com">azizkassim8@gmail.com</a></p>
                    <a class="text-link" href="https://www.google.com/maps/search/?api=1&amp;query=Iconic+Business+Plaza+Moi+Avenue+Nairobi" target="_blank" rel="noopener">Open in Google Maps <span aria-hidden="true">↗</span></a>
                </div>
                <form class="quote-form" id="quote" action="{{ $whatsAppUrl }}" aria-labelledby="quote-title">
                    <h2 id="quote-title">Request a quote</h2>
                    <div class="quote-form__row">
                        <div><label for="name">Your name</label><input id="name" required autocomplete="name"></div>
                        <div><label for="co">Company or institution</label><input id="co" autocomplete="organization"></div>
                    </div>
                    <div>
                        <label for="cat">Category</label>
                        <select id="cat">
                            <option value="">Select a category</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->name }}" @selected($category->slug === $selectedCategory)>{{ $category->name }}</option>
                            @endforeach
                            <option>Bulk order</option>
                            <option>Other supplies</option>
                        </select>
                    </div>
                    <div><label for="need">Items and quantities</label><textarea id="need" rows="3" required placeholder="Example: 10 laptops, 4 printers"></textarea></div>
                    <div class="quote-form__actions">
                        <button class="button button--amber" type="submit">Send on WhatsApp</button>
                        <a class="text-link" id="mail" href="mailto:azizkassim8@gmail.com">Send by email</a>
                    </div>
                </form>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="shell footer-inner">
            <span>&copy; {{ now()->year }} Daromo General Supplies Ltd, trading as Agilix</span>
            <a href="{{ $whatsAppUrl }}" target="_blank" rel="noopener">WhatsApp us <span aria-hidden="true">↗</span></a>
        </div>
    </footer>
</body>
</html>
