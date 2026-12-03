<template>
  <main class="auth-page">
    <div class="auth-layout">
      <header class="auth-branding">
        <div class="auth-brand">
          <span class="auth-brand-icon"><i class="bi bi-tools" aria-hidden="true"></i></span>
          Location Chantier
        </div>
        <router-link :to="{ name: 'catalog' }" class="auth-catalog-link">
          <i class="bi bi-arrow-left" aria-hidden="true"></i> <span>Catalogue</span>
        </router-link>
      </header>

      <section class="management-panel management-section auth-card" aria-labelledby="auth-title">
        <h1 id="auth-title">{{ title }}</h1>
        <slot />
        <footer class="auth-footer"><slot name="footer" /></footer>
      </section>
    </div>
  </main>
</template>

<script setup>
defineProps({ title: { type: String, required: true } })
</script>

<style scoped>
.auth-page {
  display: grid;
  min-height: 100vh;
  min-height: 100dvh;
  place-items: center;
  padding: clamp(1rem, 4vw, 3rem);
  background: #f7f7f2;
}

.auth-layout { display: grid; width: min(100%, 64rem); grid-template-columns: minmax(0, 1fr) minmax(0, .9fr); gap: clamp(1rem, 3.5vw, 3rem); align-items: center; }
.auth-branding {
  display: flex;
  min-height: clamp(31rem, 45vw, 36rem);
  flex-direction: column;
  justify-content: space-between;
  align-items: start;
  gap: 1.25rem;
  padding: clamp(1.25rem, 4vw, 2.5rem);
  border-radius: 1.25rem;
  background: linear-gradient(180deg, #171915e0, #17191523 48%, #171915e8), #22261f url('../../images/catalog-hero.webp') 77% center / cover no-repeat;
  color: #fff;
}
.auth-brand { display: flex; align-items: center; gap: .7rem; font-size: clamp(1.05rem, 2.5vw, 1.4rem); font-weight: 800; letter-spacing: -.025em; }
.auth-brand-icon { display: grid; flex: 0 0 2.5rem; height: 2.5rem; place-items: center; border-radius: .65rem; background: var(--accent); color: #211b0d; font-size: 1.1rem; }
.auth-catalog-link { display: inline-flex; align-items: center; gap: .4rem; padding: .65rem .8rem; border: 1px solid #edeee887; border-radius: .55rem; background: #20231fbb; color: #fff; font-size: .85rem; font-weight: 700; text-decoration: none; }
.auth-catalog-link:hover { background: #20231f; color: #fff; }
.auth-branding a:focus-visible { outline-color: #ffe487; }

.auth-card { padding: clamp(1.25rem, 4vw, 2.35rem); }
.auth-card h1 { margin: 0 0 1.35rem; font-size: clamp(1.8rem, 3.7vw, 2.65rem); font-weight: 800; line-height: 1.05; letter-spacing: -.05em; }
.auth-card :deep(form) { display: grid; gap: .85rem; }
.auth-card :deep(.management-action) { width: 100%; margin-top: .35rem; }
.auth-footer { margin-top: 1.2rem; padding-top: 1.1rem; border-top: 1px solid var(--line); color: var(--muted); font-size: .9rem; }
.auth-footer :deep(a) { color: #654b0c; font-weight: 750; text-underline-offset: .2em; }
.auth-footer :deep(a:hover) { color: var(--ink); }

@media (max-width: 767.98px) {
  .auth-page { align-items: start; }
  .auth-layout { grid-template-columns: minmax(0, 1fr); max-width: 30rem; }
  .auth-branding { min-height: 0; flex-direction: row; align-items: center; flex-wrap: wrap; gap: .65rem; padding: .8rem; border-radius: .9rem; background: #22261f; }
  .auth-brand { gap: .5rem; }
  .auth-brand-icon { flex-basis: 2rem; height: 2rem; font-size: .95rem; }
  .auth-catalog-link { padding: .4rem .55rem; }
}
</style>
