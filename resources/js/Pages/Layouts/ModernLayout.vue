<template>
  <div class="min-h-screen bg-[color:var(--color-bg)] text-[color:var(--color-ink)] antialiased">
    <!-- WP-style admin bar — Colin 10/22. Only renders for logged-in
         admins; hidden entirely for public visitors. Pushes the rest
         of the layout down by 32px via the pt-8 class on the wrapper
         when active (handled below via admin_bar prop). -->
    <AdminBar />

    <!-- Notice bar -->
    <div v-if="showNotice" class="fixed top-0 left-0 right-0 z-[60] bg-[#0A0B0E] text-white">
      <div class="max-w-[1280px] mx-auto px-4 lg:px-10 h-9 flex items-center justify-center gap-1.5 sm:gap-2 text-[11px] sm:text-[13px] relative">
        <template v-if="isDemoHost">
          <span class="text-white/50 hidden sm:inline">👋</span>
          <span class="text-white/70 truncate min-w-0"><span class="hidden sm:inline">You're previewing the PeptideMap demo. </span><span class="sm:hidden">Demo — </span>All vendors and data shown are fictional.</span>
          <button v-if="!isLoggedIn" @click="tryVendorDashboard" class="font-semibold text-[color:var(--color-accent-400)] hover:text-white transition-colors flex-shrink-0"><span class="hidden sm:inline">Try the vendor dashboard </span><span class="sm:hidden">Try dashboard </span>→</button>
        </template>
        <template v-else>
          <span class="text-[#5865F2] hidden sm:inline">
            <svg class="w-3.5 h-3.5 inline align-[-2px]" fill="currentColor" viewBox="0 0 24 24"><path d="M20.317 4.37a19.791 19.791 0 00-4.885-1.515.074.074 0 00-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 00-5.487 0 12.64 12.64 0 00-.617-1.25.077.077 0 00-.079-.037A19.736 19.736 0 003.677 4.37a.07.07 0 00-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 00.031.057 19.9 19.9 0 005.993 3.03.078.078 0 00.084-.028c.462-.63.874-1.295 1.226-1.994a.076.076 0 00-.041-.106 13.107 13.107 0 01-1.872-.892.077.077 0 01-.008-.128 10.2 10.2 0 00.372-.292.074.074 0 01.077-.01c3.928 1.793 8.18 1.793 12.062 0a.074.074 0 01.078.01c.12.098.246.198.373.292a.077.077 0 01-.006.127 12.299 12.299 0 01-1.873.892.077.077 0 00-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 00.084.028 19.839 19.839 0 006.002-3.03.077.077 0 00.032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 00-.031-.03z"/></svg>
          </span>
          <span class="text-white/70 truncate min-w-0"><span class="hidden sm:inline">Talk vendors, prices and codes with the community in our </span><span class="sm:hidden">Join our </span><strong class="text-white font-semibold">Discord</strong></span>
          <a href="https://discord.gg/uYj2M9XKa5" target="_blank" rel="noopener" class="font-semibold text-[color:var(--color-accent-400)] hover:text-white transition-colors flex-shrink-0">Join →</a>
        </template>
        <button
          type="button"
          @click="dismissNotice"
          aria-label="Dismiss announcement"
          class="inline-flex items-center justify-center w-8 h-8 rounded-[6px] text-white/40 hover:text-white/80 hover:bg-white/10 transition-colors flex-shrink-0 ml-1 sm:ml-2 sm:absolute sm:right-2 sm:top-1/2 sm:-translate-y-1/2 lg:right-5"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
      </div>
    </div>

    <!-- Sticky glass nav.
         Mobile: always a frosted-glass surface so the hamburger + logo
         have contrast against the (often dark) hero image at page load.
         Desktop: transparent until scrolled, so the hero can run full-bleed
         under the nav without the bar feeling heavy. -->
    <header
      :class="[
        'fixed left-0 right-0 z-50 transition-all duration-[200ms] ease-out',
        showNotice ? 'top-9' : 'top-0',
        (scrolled || mobileOpen)
          ? 'bg-white/85 backdrop-blur-xl shadow-[0_1px_2px_rgba(0,0,0,0.04)] border-b border-black/[0.04]'
          : 'bg-white/85 backdrop-blur-xl lg:bg-transparent lg:backdrop-blur-none lg:shadow-none lg:border-b-0',
      ]"
    >
      <!-- Widths are budgeted: at 1024px the old bar (6 links + text search)
           ran ~290px past the viewport and clipped Sign in / Get Listed.
           Below xl: 5 links + search icon; xl+: all links + compact search. -->
      <div class="max-w-[1280px] mx-auto px-4 lg:px-10 h-14 lg:h-16 flex items-center gap-3 lg:gap-6">
        <!-- Logo -->
        <a href="/" class="ui-focus flex items-center flex-shrink-0 min-w-0">
          <img :src="'/images/logo.png?v=2'" alt="Peptidemap" width="148" height="36" class="h-8 lg:h-9 w-auto brightness-0 translate-y-[1px]" />
        </a>

        <!-- Primary nav (desktop) -->
        <nav class="hidden lg:flex items-center gap-1 text-[13px] font-medium">
          <a
            v-for="link in navLinks"
            :key="link.href"
            :href="link.href"
            :class="[
              'ui-focus px-2.5 xl:px-3 py-1.5 rounded-[8px] transition-colors duration-200 text-[color:var(--color-ink-muted)] hover:text-[color:var(--color-ink)] hover:bg-black/[0.04]',
              link.xlOnly ? 'hidden xl:block' : '',
            ]"
          >
            {{ link.label }}
          </a>
        </nav>

        <!-- Right side -->
        <div class="ml-auto flex items-center gap-1 sm:gap-2 lg:gap-3 flex-shrink-0">
          <!-- Search box (xl+ only). Stays mounted below xl so it keeps
               owning Ctrl/Cmd+K; its modal is teleported, so `hidden` on the
               wrapper doesn't hide the palette itself.
               SearchPalette is a multi-root component (button + Teleport), so
               class attrs don't reach it — wrap so `hidden xl:block` sticks. -->
          <!-- On the homepage this fades out only while the page's own
               search box is on screen, and back in once it scrolls away.
               invisible (not hidden) keeps its width, so the nav doesn't
               shift. Stays mounted either way for Ctrl/Cmd+K. -->
          <div
            :class="[
              'hidden xl:block transition-[opacity,visibility] duration-200',
              hideHeaderSearch ? 'xl:invisible xl:opacity-0' : '',
            ]"
          >
            <SearchPalette label="Search…" />
          </div>

          <!-- Search icon (under xl — opens the SearchPalette modal directly;
               dropped the inline slide-down bar that was overflowing on mobile) -->
          <button
            type="button"
            @click="openSearch"
            class="xl:hidden p-2 rounded-[8px] text-[color:var(--color-ink-muted)] hover:text-[color:var(--color-ink)] hover:bg-black/[0.04] transition-colors"
            aria-label="Search"
          >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
          </button>

          <!-- Site-wide vendor-location filter. Reloads current URL with
               ?location={country}; server-side filters on /vendors, /products,
               and /search pick it up automatically. -->
          <!-- Shown at every width: on phones it was only inside the menu,
               so most mobile visitors never found the location filter. -->
          <div>
            <CountrySelector />
          </div>

          <!-- View Admin (staff CTA) — replaces Get Listed for admin/admin_viewer -->
          <a
            v-if="isStaff"
            href="/admin/dashboard"
            class="ui-focus hidden sm:inline-flex items-center gap-1.5 h-9 px-4 text-[13px] font-semibold text-white bg-gradient-to-b from-slate-800 to-slate-900 shadow-[0_1px_2px_rgba(10,11,14,0.08),0_4px_12px_-4px_rgba(15,23,42,0.3)] hover:-translate-y-[0.5px] hover:shadow-[0_1px_2px_rgba(10,11,14,0.1),0_6px_16px_-4px_rgba(15,23,42,0.4)] transition-all"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            View Admin
          </a>

          <!-- Try Vendor Dashboard (demo subdomain only, when not staff/logged-in) -->
          <button
            v-else-if="isDemoHost && !isLoggedIn"
            @click="tryVendorDashboard"
            class="ui-focus hidden sm:inline-flex items-center gap-1.5 h-9 px-4 text-[13px] font-semibold text-white bg-gradient-to-b from-[#0284C7] to-[#0369A1] shadow-[0_1px_2px_rgba(10,11,14,0.08),0_4px_12px_-4px_rgba(2,132,199,0.3)] hover:-translate-y-[0.5px] hover:shadow-[0_1px_2px_rgba(10,11,14,0.1),0_6px_16px_-4px_rgba(2,132,199,0.4)] transition-all"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            Try Vendor Dashboard
          </button>

          <!-- Signed-out default: Sign in link + Get Listed CTA side-by-side.
               Sign in is a ghost link (secondary), Get Listed keeps the gradient (primary).
               Same /login endpoint handles vendors + customers — role-based redirect after auth. -->
          <template v-else>
            <Link
              v-if="!isLoggedIn"
              :href="loginHref"
              class="ui-focus hidden sm:inline-flex items-center h-9 px-3 text-[13px] font-medium text-[color:var(--color-ink-muted)] hover:text-[color:var(--color-ink)] transition-colors"
            >
              Sign in
            </Link>
            <!-- Logged-in customer: link to their account (skips vendors/admins — they get their own dashboards above) -->
            <Link
              v-else-if="isCustomer"
              href="/account/wishlist"
              class="ui-focus hidden sm:inline-flex items-center gap-1.5 h-9 px-3 text-[13px] font-medium text-[color:var(--color-ink-muted)] hover:text-[color:var(--color-ink)] transition-colors"
            >
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              Account
            </Link>
            <a
              href="/become-a-vendor"
              class="ui-focus hidden sm:inline-flex items-center gap-1.5 h-9 px-4 text-[13px] font-semibold text-white bg-gradient-to-b from-[#0284C7] to-[#0369A1] shadow-[0_1px_2px_rgba(10,11,14,0.08),0_4px_12px_-4px_rgba(2,132,199,0.3)] hover:-translate-y-[0.5px] hover:shadow-[0_1px_2px_rgba(10,11,14,0.1),0_6px_16px_-4px_rgba(2,132,199,0.4)] transition-all"
            >
              Get Listed
              <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
            </a>
          </template>

          <!-- Hamburger (below lg) -->
          <button
            @click="mobileOpen = !mobileOpen"
            class="lg:hidden p-2 rounded-[8px] border border-[color:var(--color-hairline)] text-[color:var(--color-ink)] hover:bg-black/[0.04] transition-colors"
            :aria-expanded="mobileOpen"
            aria-label="Open menu"
          >
            <svg v-if="!mobileOpen" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h18M3 6h18M3 18h18"/></svg>
            <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
          </button>
        </div>
      </div>

      <!-- Hidden SearchPalette instance the mobile header magnifier opens
           programmatically. Wrapped so `hidden` actually hides the trigger button. -->
      <div class="hidden">
        <SearchPalette ref="mobileSearchRef" :shortcut="false" />
      </div>
    </header>

    <!-- Mobile nav overlay -->
    <Transition name="mobile-nav">
      <div v-if="mobileOpen" class="fixed inset-0 z-40 lg:hidden" @click="mobileOpen = false">
        <!-- Backdrop -->
        <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" />
        <!-- Drawer — full-height right side, ~85% width capped at 360px -->
        <div
          class="absolute top-0 right-0 bottom-0 w-[85%] max-w-[360px] bg-white shadow-2xl flex flex-col"
          :class="showNotice ? 'pt-9' : 'pt-0'"
          @click.stop
        >
          <!-- Drawer header: logo + close -->
          <div class="flex-shrink-0 flex items-center justify-between px-5 h-14 border-b border-[color:var(--color-hairline)]">
            <img :src="'/images/logo.png?v=2'" alt="Peptidemap" width="115" height="28" class="h-7 w-auto brightness-0" />
            <button
              @click="mobileOpen = false"
              class="p-2 -mr-2 rounded-[8px] text-[color:var(--color-ink-muted)] hover:text-[color:var(--color-ink)] hover:bg-black/[0.04] transition-colors"
              aria-label="Close menu"
            >
              <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
          </div>

          <!-- Search built into the drawer -->
          <div class="flex-shrink-0 px-5 py-4 border-b border-[color:var(--color-hairline)] space-y-3">
            <SearchPalette :shortcut="false" @navigate="mobileOpen = false" />
            <CountrySelector />
          </div>

          <!-- Nav links -->
          <nav class="flex-1 overflow-y-auto px-3 py-3">
            <div class="text-[10px] uppercase tracking-[0.12em] font-semibold text-[color:var(--color-ink-subtle)] px-3 py-2">Browse</div>
            <a
              v-for="link in navLinks"
              :key="link.href"
              :href="link.href"
              class="ui-focus flex items-center justify-between px-3 py-3 rounded-[10px] text-[15px] font-medium text-[color:var(--color-ink)] hover:bg-black/[0.04] transition-colors"
              @click="mobileOpen = false"
            >
              <span>{{ link.label }}</span>
              <svg class="w-4 h-4 text-[color:var(--color-ink-subtle)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6"/></svg>
            </a>
          </nav>

          <!-- Footer CTA pinned to bottom -->
          <div class="flex-shrink-0 px-5 py-4 border-t border-[color:var(--color-hairline)] bg-[color:var(--color-bg)]">
            <a
              v-if="isStaff"
              href="/admin/dashboard"
              class="ui-focus flex items-center justify-center gap-2 h-11 rounded-[10px] text-[14px] font-semibold text-white bg-gradient-to-b from-slate-800 to-slate-900 shadow-sm transition-all hover:-translate-y-[0.5px]"
              @click="mobileOpen = false"
            >
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
              View Admin
            </a>
            <button
              v-else-if="isDemoHost && !isLoggedIn"
              @click="() => { mobileOpen = false; tryVendorDashboard() }"
              class="ui-focus w-full flex items-center justify-center gap-2 h-11 rounded-[10px] text-[14px] font-semibold text-white bg-gradient-to-b from-[#0284C7] to-[#0369A1] shadow-sm transition-all hover:-translate-y-[0.5px]"
            >
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
              Try Vendor Dashboard
            </button>
            <template v-else>
              <a
                href="/become-a-vendor"
                class="ui-focus flex items-center justify-center gap-2 h-11 rounded-[10px] text-[14px] font-semibold text-white bg-gradient-to-b from-[#0284C7] to-[#0369A1] shadow-sm transition-all hover:-translate-y-[0.5px]"
                @click="mobileOpen = false"
              >
                Get Listed
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
              </a>
              <Link
                v-if="!isLoggedIn"
                :href="loginHref"
                class="ui-focus mt-2 flex items-center justify-center h-11 rounded-[10px] text-[14px] font-medium text-[color:var(--color-ink-muted)] hover:text-[color:var(--color-ink)] border border-[color:var(--color-hairline)] transition-colors"
                @click="mobileOpen = false"
              >
                Sign in
              </Link>
              <Link
                v-else-if="isCustomer"
                href="/account/wishlist"
                class="ui-focus mt-2 flex items-center justify-center gap-2 h-11 rounded-[10px] text-[14px] font-medium text-[color:var(--color-ink-muted)] hover:text-[color:var(--color-ink)] border border-[color:var(--color-hairline)] transition-colors"
                @click="mobileOpen = false"
              >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                Account
              </Link>
            </template>
          </div>
        </div>
      </div>
    </Transition>

    <!-- Page content -->
    <main :class="showNotice ? 'pt-[86px] lg:pt-[100px]' : 'pt-14 lg:pt-16'">
      <slot />
    </main>

    <!-- Footer -->
    <footer class="bg-[#0A0B0E] text-white">
      <!-- Newsletter + CTA hero area -->
      <div class="relative overflow-hidden">
        <div class="absolute inset-0" :style="{ background: 'radial-gradient(ellipse 800px 400px at 50% 0%, rgba(14,165,233,0.12) 0%, transparent 70%)' }" />
        <div class="absolute top-0 left-1/2 -translate-x-1/2 w-[120%] h-px bg-gradient-to-r from-transparent via-white/10 to-transparent" />

        <div class="relative max-w-[1280px] mx-auto px-5 lg:px-10 pt-16 lg:pt-20 pb-12 lg:pb-16">
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-10 lg:gap-20">
            <!-- Left: brand + newsletter -->
            <div>
              <img :src="'/images/logo.png?v=2'" alt="Peptidemap" width="165" height="40" loading="lazy" class="h-10 w-auto brightness-0 invert mb-5" />
              <p class="text-[15px] text-white/45 leading-relaxed mb-8 max-w-md">
                Compare research-peptide vendors, prices, coupons and vendor-published COAs.
              </p>
              <div>
                <h4 class="text-[13px] font-semibold text-white mb-1">Weekly price drops and new coupon codes</h4>
                <p class="text-[12px] text-white/40 mb-3">One email a week. Unsubscribe anytime.</p>
                <form @submit.prevent="subscribeNewsletter" class="relative flex gap-0 max-w-sm">
                  <label for="footer-newsletter-email" class="sr-only">Email address</label>
                  <input
                    id="footer-newsletter-email"
                    v-model="newsletterEmail"
                    type="email"
                    autocomplete="email"
                    placeholder="you@example.com"
                    class="flex-1 min-w-0 h-11 px-4 bg-white/[0.06] border border-white/[0.1] border-r-0 text-sm text-white placeholder:text-white/25 focus:outline-none focus:border-white/20 transition-colors"
                    required
                  />
                  <!-- Honeypot: hidden from people, filled in by bots. -->
                  <div class="absolute -left-[9999px] w-px h-px overflow-hidden" aria-hidden="true">
                    <label>Website <input v-model="newsletterWebsite" type="text" name="website" tabindex="-1" autocomplete="off" /></label>
                  </div>
                  <button type="submit" :disabled="newsletterLoading" class="h-11 px-6 bg-white text-[#0A0B0E] text-[13px] font-semibold hover:bg-white/90 transition-colors flex-shrink-0 disabled:opacity-60">
                    {{ newsletterLoading ? '...' : 'Subscribe' }}
                  </button>
                </form>
                <p v-if="newsletterMsg" :class="['text-[12px] mt-2', newsletterOk ? 'text-sky-300' : 'text-red-400']" role="status">{{ newsletterMsg }}</p>
              </div>
            </div>

            <!-- Right: link columns (2x2 grid) -->
            <div class="grid grid-cols-2 gap-8">
              <div v-for="col in footerColumns" :key="col.title">
                <h4 class="text-[11px] uppercase tracking-[0.1em] font-semibold text-white/30 mb-4">
                  {{ col.title }}
                </h4>
                <ul class="space-y-2.5">
                  <li v-for="link in col.links" :key="link.href">
                    <a :href="link.href" class="text-[13px] text-white/50 hover:text-white transition-colors">
                      {{ link.label }}
                    </a>
                  </li>
                </ul>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- RUO notice -->
      <div class="border-t border-white/[0.06]">
        <div class="max-w-[1280px] mx-auto px-5 lg:px-10 py-4">
          <p class="text-[11px] text-white/25 leading-relaxed">
            <strong class="text-white/35">Research Use Only (RUO).</strong> All products listed on PeptideMap are intended for laboratory and research purposes only. They are not intended for human consumption, therapeutic use, or self-administration. PeptideMap is a directory and comparison service — we do not sell, distribute, or endorse peptides for any non-research purpose. Always comply with applicable laws and regulations.
          </p>
        </div>
      </div>

      <!-- Bottom bar -->
      <div class="border-t border-white/[0.06]">
        <div class="max-w-[1280px] mx-auto px-5 lg:px-10 py-5 flex flex-col sm:flex-row items-center justify-between gap-4">
          <p class="text-[12px] text-white/20 ui-mono">
            © {{ currentYear }} Peptidemap
          </p>
          <div class="flex items-center gap-4">
            <div class="flex items-center gap-3">
              <a href="https://www.instagram.com/peptide.map/" target="_blank" rel="noopener" class="text-white/30 hover:text-white/70 transition-colors" aria-label="Instagram"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z"/></svg></a>
              <a href="https://www.facebook.com/peptidemap/" target="_blank" rel="noopener" class="text-white/30 hover:text-white/70 transition-colors" aria-label="Facebook"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg></a>
              <a href="https://discord.gg/uYj2M9XKa5" target="_blank" rel="noopener" class="text-white/30 hover:text-white/70 transition-colors" aria-label="Discord"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M20.317 4.37a19.791 19.791 0 00-4.885-1.515.074.074 0 00-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 00-5.487 0 12.64 12.64 0 00-.617-1.25.077.077 0 00-.079-.037A19.736 19.736 0 003.677 4.37a.07.07 0 00-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 00.031.057 19.9 19.9 0 005.993 3.03.078.078 0 00.084-.028c.462-.63.874-1.295 1.226-1.994a.076.076 0 00-.041-.106 13.107 13.107 0 01-1.872-.892.077.077 0 01-.008-.128 10.2 10.2 0 00.372-.292.074.074 0 01.077-.01c3.928 1.793 8.18 1.793 12.062 0a.074.074 0 01.078.01c.12.098.246.198.373.292a.077.077 0 01-.006.127 12.299 12.299 0 01-1.873.892.077.077 0 00-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 00.084.028 19.839 19.839 0 006.002-3.03.077.077 0 00.032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 00-.031-.03z"/></svg></a>
            </div>
            <span class="w-px h-3 bg-white/[0.06]" />
            <div class="flex items-center gap-4 text-[12px] text-white/20">
              <a href="/privacy" class="hover:text-white/40 transition-colors">Privacy</a>
              <a href="/terms" class="hover:text-white/40 transition-colors">Terms</a>
              <a href="/disclaimer" class="hover:text-white/40 transition-colors">Disclaimer</a>
            </div>
          </div>
        </div>
      </div>
    </footer>

    <!-- Discord join toast — bottom-right after 25s of dwell, dismissible.
         Doesn't render on demo host or if the user dismissed within 30 days. -->
    <transition
      enter-active-class="transition-all duration-300 ease-out"
      enter-from-class="opacity-0 translate-y-4"
      enter-to-class="opacity-100 translate-y-0"
      leave-active-class="transition-all duration-200 ease-in"
      leave-from-class="opacity-100 translate-y-0"
      leave-to-class="opacity-0 translate-y-4"
    >
      <div v-if="showDiscordToast" class="fixed bottom-4 right-4 z-[70] w-[calc(100vw-2rem)] sm:w-[340px] max-w-sm">
        <div class="bg-[#0A0B0E] border border-white/[0.08] rounded-[14px] shadow-[0_20px_50px_rgba(0,0,0,0.35)] p-4 relative">
          <button
            type="button"
            @click="dismissDiscordToast"
            aria-label="Dismiss Discord invite"
            class="absolute top-1.5 right-1.5 inline-flex items-center justify-center w-8 h-8 rounded-[8px] text-white/40 hover:text-white/80 hover:bg-white/10 transition-colors"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
          </button>
          <div class="flex items-start gap-3 pr-6">
            <div class="flex-shrink-0 w-10 h-10 rounded-[10px] bg-[#5865F2]/15 border border-[#5865F2]/30 flex items-center justify-center">
              <svg class="w-5 h-5 text-[#5865F2]" fill="currentColor" viewBox="0 0 24 24"><path d="M20.317 4.37a19.791 19.791 0 00-4.885-1.515.074.074 0 00-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 00-5.487 0 12.64 12.64 0 00-.617-1.25.077.077 0 00-.079-.037A19.736 19.736 0 003.677 4.37a.07.07 0 00-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 00.031.057 19.9 19.9 0 005.993 3.03.078.078 0 00.084-.028c.462-.63.874-1.295 1.226-1.994a.076.076 0 00-.041-.106 13.107 13.107 0 01-1.872-.892.077.077 0 01-.008-.128 10.2 10.2 0 00.372-.292.074.074 0 01.077-.01c3.928 1.793 8.18 1.793 12.062 0a.074.074 0 01.078.01c.12.098.246.198.373.292a.077.077 0 01-.006.127 12.299 12.299 0 01-1.873.892.077.077 0 00-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 00.084.028 19.839 19.839 0 006.002-3.03.077.077 0 00.032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 00-.031-.03z"/></svg>
            </div>
            <div class="min-w-0 flex-1">
              <div class="text-[14px] font-semibold text-white">Join the Peptidemap Discord</div>
              <div class="text-[12px] text-white/60 mt-0.5 leading-snug">Ask questions and compare notes on vendors, prices and codes. Free to join.</div>
              <a
                href="https://discord.gg/uYj2M9XKa5"
                target="_blank"
                rel="noopener"
                @click="dismissDiscordToast"
                class="inline-flex items-center gap-1.5 mt-3 h-8 px-3 bg-[#5865F2] hover:bg-[#4752c4] text-white text-[12px] font-semibold rounded-[8px] transition-colors"
              >
                Join server
                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
              </a>
            </div>
          </div>
        </div>
      </div>
    </transition>

    <!-- Email signup slide-in: once per visitor, never for signed-in
         users, and it takes the Discord toast's place in a page view. -->
    <EmailCapture v-if="emailCaptureAllowed" :raised="emailCaptureRaised" />
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted, watch, computed } from 'vue'
import { usePage, Link } from '@inertiajs/vue3'
import Button from '@/components/ui/Button.vue'
import SearchPalette from '@/components/ui/SearchPalette.vue'
import { homeSearchInView } from '@/composables/useHomeSearchInView'
import CountrySelector from '@/components/ui/CountrySelector.vue'
import AdminBar from '@/components/AdminBar.vue'
import EmailCapture from '@/components/EmailCapture.vue'
import { useEmailSignup, emailCaptureEligible } from '@/composables/useEmailSignup'

const page = usePage()
const onHomepage = computed(() => page.component === 'Frontend/WelcomeV2')
const hideHeaderSearch = computed(() => onHomepage.value && homeSearchInView.value)
const isStaff = computed(() => {
  const role = page.props.auth?.user?.role
  return role === 'admin' || role === 'admin_viewer'
})
const isDemoHost = computed(() => page.props.is_demo_host === true)
const isLoggedIn = computed(() => !!page.props.auth?.user)
const isCustomer = computed(() => page.props.auth?.user?.role === 'customer')
// Preserve the current page URL so the login redirects back after auth.
const loginHref = computed(() => {
  if (typeof window === 'undefined') return '/login'
  const path = window.location.pathname + window.location.search + window.location.hash
  return `/login?redirect=${encodeURIComponent(path)}`
})

function tryVendorDashboard() {
  // Posts to /demo/preview-vendor which auto-logs in as Helix Research and
  // redirects to /vendor/dashboard with a "demo preview" banner.
  const form = document.createElement('form')
  form.method = 'POST'
  form.action = '/demo/preview-vendor'
  const token = document.createElement('input')
  token.type = 'hidden'
  token.name = '_token'
  token.value = page.props.csrf_token
  form.appendChild(token)
  document.body.appendChild(form)
  form.submit()
}

const scrolled = ref(false)
const mobileOpen = ref(false)
const mobileSearchRef = ref(null)
function openSearch() {
  mobileSearchRef.value?.show?.()
}
// Top announcement bar. Dismissal is remembered for 30 days.
const NOTICE_KEY = 'pmap.notice-bar.dismissed'
const NOTICE_TTL_MS = 30 * 86400 * 1000
function noticeDismissedRecently() {
  try {
    return Date.now() - Number(localStorage.getItem(NOTICE_KEY) || 0) < NOTICE_TTL_MS
  } catch {
    return false
  }
}
const showNotice = ref(typeof window === 'undefined' ? true : !noticeDismissedRecently())
function dismissNotice() {
  showNotice.value = false
  try { localStorage.setItem(NOTICE_KEY, String(Date.now())) } catch {}
}
const currentYear = new Date().getFullYear()

// Email signup slide-in (Dec 8 2026). Not for signed-in users, the demo
// host, account and vendor-signup pages, or the email preferences page.
// Pages with a phone sticky bar raise it above the bar.
const EMAIL_CAPTURE_EXCLUDED = /^(Frontend\/(Account\/|BecomeVendor|VendorBadge|VendorIntegration|EmailSubscription)|Vendor\/)/
const emailCaptureAllowed = computed(() => !isLoggedIn.value
  && !isDemoHost.value
  && !EMAIL_CAPTURE_EXCLUDED.test(page.component || ''))
const emailCaptureRaised = computed(() => ['Frontend/ProductDetail', 'Frontend/Calculator'].includes(page.component))
// The slide-in and the Discord toast never share a page view; the email
// ask goes first, and the toast waits until it is done or dismissed.
const emailCaptureWanted = emailCaptureAllowed.value && emailCaptureEligible()

// Discord join toast: bottom-right after 25s of dwell, shown at most once
// per visitor (and never after a dismissal). If storage is unavailable we
// skip it rather than nag on every page.
const showDiscordToast = ref(false)
let discordToastTimer = null
if (typeof window !== 'undefined' && !isDemoHost.value && !emailCaptureWanted) {
  let alreadySeen = true
  try {
    alreadySeen = !!localStorage.getItem('pmap.discord-toast.shown')
      || !!localStorage.getItem('pmap.discord-toast.dismissed')
  } catch {}
  if (!alreadySeen) {
    discordToastTimer = setTimeout(() => {
      showDiscordToast.value = true
      try { localStorage.setItem('pmap.discord-toast.shown', String(Date.now())) } catch {}
    }, 25000)
  }
}
function dismissDiscordToast() {
  showDiscordToast.value = false
  try { localStorage.setItem('pmap.discord-toast.dismissed', String(Date.now())) } catch {}
}

// Footer signup: the weekly email. Confirms by email first.
const {
  email: newsletterEmail,
  website: newsletterWebsite,
  loading: newsletterLoading,
  status: newsletterStatus,
  message: newsletterMsg,
  submit: submitNewsletter,
} = useEmailSignup('footer')
const newsletterOk = computed(() => newsletterStatus.value === 'confirm' || newsletterStatus.value === 'subscribed')

function subscribeNewsletter() {
  submitNewsletter()
}

// xlOnly: left out of the desktop bar from 1024 to 1279px, where the full
// set doesn't fit beside the account buttons. Always in the mobile drawer,
// and the footer links both.
const navLinks = [
  { href: '/vendors', label: 'Vendors' },
  { href: '/products', label: 'Peptides' },
  { href: '/compare', label: 'Compare' },
  { href: '/deals', label: 'Deals' },
  { href: '/encyclopedia', label: 'Encyclopedia' },
  { href: '/calculator', label: 'Calculator', xlOnly: true },
  { href: '/news', label: 'Research', xlOnly: true },
]

const footerColumns = [
  {
    title: 'Discover',
    links: [
      { href: '/vendors', label: 'All vendors' },
      { href: '/products', label: 'All compounds' },
      { href: '/compare', label: 'Price comparison' },
      { href: '/deals', label: 'Deals & offers' },
    ],
  },
  {
    title: 'Learn',
    links: [
      { href: '/encyclopedia', label: 'Encyclopedia' },
      { href: '/news', label: 'Research' },
      { href: '/blogs', label: 'Blog' },
      { href: '/guides', label: 'Guides' },
      { href: '/calculator', label: 'Peptide calculator' },
    ],
  },
  {
    title: 'For vendors',
    links: [
      { href: '/become-a-vendor', label: 'Get listed' },
      { href: '/vendor/login', label: 'Vendor dashboard' },
    ],
  },
  {
    title: 'Company',
    links: [
      { href: '/about', label: 'About' },
      { href: '/contact', label: 'Contact' },
      { href: '/privacy', label: 'Privacy policy' },
      { href: '/terms', label: 'Terms of service' },
    ],
  },
]

function handleScroll() {
  scrolled.value = window.scrollY > 12
}

// Lock body scroll when mobile nav is open
watch(mobileOpen, (open) => {
  document.body.style.overflow = open ? 'hidden' : ''
})

// GA4 outbound-click tracker. Advantage Collective Oct 2026 audit flagged
// that vendor clicks (our main business event) weren't registering as a
// standard GA4 web event — the server-side Measurement Protocol fire on
// /go/ redirects doesn't show in standard "Events" / "Key Events" reports.
// Delegated listener on document catches every click on an anchor whose
// href starts with /go/ (every Buy / View Product button on the site uses
// that path), fires a client-side gtag event with transport:beacon so the
// request survives the page unload. GA4 can then mark 'outbound_click' as
// a Key Event in the UI and the agency can measure which pages convert.
function handleOutboundClick(e) {
  const a = e.target.closest?.('a[href]')
  if (!a) return
  const href = a.getAttribute('href') || ''
  if (!href.startsWith('/go/')) return
  const productId = href.match(/^\/go\/(\d+)/)?.[1]
  const brand = a.dataset.brandSlug || a.dataset.brand || null
  const productName = a.dataset.productName || a.textContent?.trim().slice(0, 100) || null
  try {
    if (typeof window.gtag === 'function') {
      window.gtag('event', 'outbound_click', {
        transport_type: 'beacon',
        event_category: 'vendor',
        event_label: brand || productName,
        product_id: productId,
        brand_slug: brand,
        product_name: productName,
        page_path: window.location.pathname,
      })
    }
    (window.dataLayer = window.dataLayer || []).push({
      event: 'vendor_click',
      product_id: productId,
      brand_slug: brand,
      product_name: productName,
      page_path: window.location.pathname,
    })
  } catch { /* never block the redirect */ }
}

onMounted(() => {
  handleScroll()
  window.addEventListener('scroll', handleScroll, { passive: true })
  document.addEventListener('click', handleOutboundClick, { capture: true })
})
onUnmounted(() => {
  clearTimeout(discordToastTimer)
  window.removeEventListener('scroll', handleScroll)
  document.removeEventListener('click', handleOutboundClick, { capture: true })
  document.body.style.overflow = ''
})
</script>

<style scoped>
.mobile-nav-enter-active,
.mobile-nav-leave-active {
  transition: opacity 0.2s ease;
}
.mobile-nav-enter-active > div:last-child,
.mobile-nav-leave-active > div:last-child {
  transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1);
}
.mobile-nav-enter-from,
.mobile-nav-leave-to {
  opacity: 0;
}
.mobile-nav-enter-from > div:last-child {
  transform: translateX(100%);
}
.mobile-nav-leave-to > div:last-child {
  transform: translateX(100%);
}
</style>
