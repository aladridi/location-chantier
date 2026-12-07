<template>
  <section v-if="support" class="catalog-support" aria-labelledby="catalog-support-title">
    <header>
      <h2 id="catalog-support-title">{{ support.title }}</h2>
      <p v-if="support.description">{{ support.description }}</p>
    </header>
    <ul class="support-cards" role="list">
      <li v-for="(card, index) in support.cards" :key="index" class="support-card">
        <span class="support-icon" aria-hidden="true"><i class="bi" :class="'bi-' + card.icon"></i></span>
        <h3>{{ card.title }}</h3>
        <p v-if="card.description">{{ card.description }}</p>
        <a v-if="card.href" :href="card.href" class="support-link">
          {{ card.label }} <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
        </a>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { homeSupportApi } from '../api/homeSupport'

const support = ref(null)

onMounted(async () => {
  try {
    support.value = await homeSupportApi.loadPublic()
  } catch {
    support.value = null
  }
})
</script>

<style scoped>
.catalog-support {
  margin-top: clamp(2rem, 5vw, 3.75rem);
  overflow-wrap: anywhere;
}
.catalog-support h2 {
  margin: 0;
  font-size: clamp(1.6rem, 3.2vw, 2.25rem);
  font-weight: 800;
  letter-spacing: -.045em;
}
.catalog-support p { margin: .45rem 0 0; color: var(--catalog-muted); }
.support-cards {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr));
  gap: .85rem;
  margin: 1.15rem 0 0;
  padding: 0;
  list-style: none;
}
.support-card {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  padding: clamp(1rem, 2vw, 1.5rem);
  border: 1px solid var(--catalog-line);
  border-radius: .9rem;
  background: #fff;
}
.support-icon {
  display: grid;
  width: 2.75rem;
  height: 2.75rem;
  place-items: center;
  margin-bottom: .85rem;
  border-radius: 50%;
  background: #fff0b8;
  color: #604708;
  font-size: 1.15rem;
}
.support-card h3 { margin: 0; font-size: 1.05rem; font-weight: 800; }
.support-card p { margin-bottom: .65rem; font-size: .93rem; }
.support-link {
  display: inline-flex;
  align-items: center;
  gap: .5rem;
  min-height: 2.75rem;
  margin-top: auto;
  color: #654b0c;
  font-weight: 750;
  text-underline-offset: .2em;
}
.support-link:hover { color: var(--catalog-ink); }
.support-link:focus-visible { outline: 2px solid #6e5305; outline-offset: 3px; }
</style>
