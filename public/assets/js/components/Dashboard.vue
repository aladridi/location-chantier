<template>
  <main class="management-page">
    <header class="management-heading">
      <div>
        <h1>Tableau de bord</h1>
        <p>Suivez votre parc de matériel, vos locations et vos réservations.</p>
      </div>
      <router-link :to="{ name: 'equipment.create' }" class="management-action">
        <i class="bi bi-plus-lg" aria-hidden="true"></i> Ajouter un équipement
      </router-link>
    </header>

    <section class="overview-grid" aria-label="Indicateurs du parc" :aria-busy="loadingOverview">
      <article v-for="stat in stats" :key="stat.label" class="management-panel overview-card" :class="stat.tone">
        <div class="overview-icon"><i class="bi" :class="stat.icon" aria-hidden="true"></i></div>
        <div class="overview-copy">
          <h2>{{ stat.label }}</h2>
          <p class="overview-value">{{ formatCount(stat.value) }}</p>
          <p v-if="stat.detail" class="overview-detail">{{ stat.detail }}</p>
        </div>
      </article>
    </section>

    <section class="management-panel dashboard-panel" aria-labelledby="ending-rentals-title" :aria-busy="loadingEndingRentals">
      <header class="panel-heading">
        <div>
          <h2 id="ending-rentals-title">Retours à venir</h2>
          <p class="ending-period">Aujourd’hui et les trois prochains jours</p>
        </div>
        <span class="recent-icon ending-icon"><i class="bi bi-calendar-event" aria-hidden="true"></i></span>
      </header>

      <p v-if="loadingEndingRentals" class="ending-state" role="status">Chargement des retours…</p>
      <p v-else-if="endingRentals === null" class="ending-state" role="status">Impossible de charger les retours à venir.</p>
      <ul v-else-if="endingRentals.length" class="recent-list">
        <li v-for="rental in endingRentals" :key="rental.id">
          <router-link :to="{ name: 'rental.show', params: { id: rental.id } }" class="recent-rental ending-rental">
            <div class="recent-rental-main">
              <strong>{{ rental.equipment_name }}</strong>
              <span>Location nº {{ rental.id }}</span>
            </div>
            <time :datetime="rental.end_date" class="management-status rental-status ending-date">{{ formatReturnDate(rental.end_date) }}</time>
            <i class="bi bi-chevron-right rental-arrow" aria-hidden="true"></i>
          </router-link>
        </li>
      </ul>
      <p v-else class="ending-state">Aucun retour prévu sur cette période.</p>
    </section>

    <div class="dashboard-grid">
      <section class="management-panel dashboard-panel booking-panel" aria-labelledby="booking-amounts-title">
        <header class="panel-heading">
          <h2 id="booking-amounts-title">Montants des réservations</h2>
          <div class="currency-select">
            <label for="dashboard-currency">Devise</label>
            <select id="dashboard-currency" v-model="currency" class="form-select form-select-sm" :disabled="loadingFinance">
              <option value="TND">TND</option>
              <option value="EUR">EUR</option>
            </select>
          </div>
        </header>

        <div :aria-busy="loadingFinance">
          <dl class="booking-metrics">
            <div v-for="metric in bookingMetrics" :key="metric.label">
              <dt>{{ metric.label }}</dt>
              <dd>{{ metric.value }}</dd>
            </div>
          </dl>

          <p v-if="bookingsWithoutCommission" class="commission-note">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span>
              {{ bookingsWithoutCommission }} {{ bookingsWithoutCommission === 1 ? 'réservation sans taux enregistré' : 'réservations sans taux enregistré' }}.
              Le volume inclut ces réservations. La répartition utilise les taux enregistrés.
            </span>
          </p>

          <div class="monthly-bookings">
            <h3>Évolution mensuelle</h3>
            <div v-if="showChart" class="chart-frame">
              <canvas ref="revenueChart" role="img" aria-label="Volume réservé et commissions prévues par mois de réservation"></canvas>
            </div>
            <div v-else class="panel-state">
              <p v-if="loadingFinance" role="status">Chargement des montants…</p>
              <p v-else-if="monthlyAmounts.length">Aucune réservation confirmée sur cette période en {{ currency }}.</p>
              <p v-else>Données mensuelles indisponibles.</p>
            </div>
          </div>
        </div>
      </section>

      <section class="management-panel dashboard-panel recent-panel" aria-labelledby="recent-rentals-title">
        <header class="panel-heading">
          <div>
            <h2 id="recent-rentals-title">Locations récentes</h2>
            <router-link :to="{ name: 'rentals' }" class="all-rentals">
              Toutes les locations <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </router-link>
          </div>
          <span class="recent-icon"><i class="bi bi-clock-history" aria-hidden="true"></i></span>
        </header>
        <div v-if="loadingRecent" class="panel-state recent-state" role="status">
          <p>Chargement des locations…</p>
        </div>
        <ul v-else-if="recentRentals.length" class="recent-list">
          <li v-for="rental in recentRentals" :key="rental.id">
            <router-link :to="{ name: 'rental.show', params: { id: rental.id } }" class="recent-rental">
              <div class="recent-rental-main">
                <strong>{{ rental.equipment_name }}</strong>
                <span>{{ rental.client_name }}</span>
              </div>
              <span class="management-status rental-status" :class="rental.status">{{ rental.status_label }}</span>
              <span class="rental-date"><i class="bi bi-calendar3" aria-hidden="true"></i>{{ rental.date_range }}</span>
              <i class="bi bi-chevron-right rental-arrow" aria-hidden="true"></i>
            </router-link>
          </li>
        </ul>
        <div v-else class="panel-state recent-state">
          <i class="bi bi-inbox" aria-hidden="true"></i>
          <p>Aucune location récente.</p>
        </div>
      </section>
    </div>
  </main>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useEquipmentStore } from '../stores/equipment'
import { useRentalStore } from '../stores/rental'
import Chart from 'chart.js/auto'
import { formatMoney, minorPerUnit } from '../money'

const equipmentStore = useEquipmentStore()
const rentalStore = useRentalStore()

const revenueChart = ref(null)
const currency = ref('TND')
const loadingOverview = ref(true)
const loadingRecent = ref(true)
const loadingEndingRentals = ref(true)
const endingRentals = ref(null)
const loadingFinance = ref(true)
let chartInstance = null

const numberFormat = new Intl.NumberFormat('fr-FR')
const monthFormat = new Intl.DateTimeFormat('fr-FR', { month: 'short', timeZone: 'UTC' })
const fullMonthFormat = new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric', timeZone: 'UTC' })
const returnDateFormat = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', timeZone: 'UTC' })
const formatReturnDate = date => returnDateFormat.format(new Date(date))
const formatCount = value => value == null ? '—' : numberFormat.format(value)

const recentRentals = computed(() => rentalStore.recent)
const stats = computed(() => {
  const equipment = equipmentStore.stats
  const rentals = rentalStore.stats
  return [
    {
      label: 'Équipements',
      value: equipment.total,
      detail: equipment.available == null ? '' : `${formatCount(equipment.available)} disponibles`,
      icon: 'bi-tools',
      tone: 'equipment-tone'
    },
    {
      label: 'Locations actives',
      value: rentals.active,
      detail: rentals.overdue == null ? '' : `${formatCount(rentals.overdue)} en retard`,
      icon: 'bi-calendar2-check',
      tone: 'rental-tone'
    },
    {
      label: 'Équipements en maintenance',
      value: equipment.needs_maintenance,
      icon: 'bi-wrench-adjustable',
      tone: 'maintenance-tone'
    }
  ]
})

const matchingStats = computed(() => rentalStore.stats.currency === currency.value && !loadingFinance.value ? rentalStore.stats : {})
const bookingsWithoutCommission = computed(() => Number(matchingStats.value.bookings_without_commission || 0))
const displayMinorAmount = amount => formatMoney(amount / minorPerUnit(currency.value), currency.value)

const bookingMetrics = computed(() => {
  const stats = matchingStats.value
  const hasBookingTotals = stats.booking_amount_minor !== undefined
  const canShowSplit = hasBookingTotals
    && (bookingsWithoutCommission.value === 0 || Number(stats.confirmed_bookings) > bookingsWithoutCommission.value)
  return [
    { label: 'Volume réservé', value: hasBookingTotals ? displayMinorAmount(stats.booking_amount_minor) : '—' },
    { label: 'Commissions prévues', value: canShowSplit ? displayMinorAmount(stats.platform_commission_minor) : '—' },
    { label: 'Part des propriétaires', value: canShowSplit ? displayMinorAmount(stats.owner_share_minor) : '—' }
  ]
})

const monthlyAmounts = computed(() => {
  const amounts = rentalStore.monthlyBookingAmounts
  return amounts[0]?.currency === currency.value ? amounts : []
})
const showChart = computed(() => !loadingFinance.value && monthlyAmounts.value.some(item => Number(item.confirmed_bookings) > 0))

async function loadFinance(selected) {
  loadingFinance.value = true
  try {
    await Promise.all([rentalStore.fetchStats(selected), rentalStore.fetchMonthlyBookingAmounts(selected)])
  } finally {
    loadingFinance.value = false
  }
}

async function loadEndingRentals() {
  try {
    endingRentals.value = await rentalStore.fetchEndingSoon()
  } catch {
    endingRentals.value = null
  } finally {
    loadingEndingRentals.value = false
  }
}

onMounted(() => {
  Promise.all([equipmentStore.fetchStats(), loadFinance(currency.value)]).finally(() => { loadingOverview.value = false })
  rentalStore.fetchRecent(5).finally(() => { loadingRecent.value = false })
  loadEndingRentals()
})

watch(currency, loadFinance)
watch(revenueChart, (canvas) => {
  chartInstance?.destroy()
  chartInstance = null
  if (!canvas) return

  const selected = currency.value
  const unit = minorPerUnit(selected)
  const data = monthlyAmounts.value
  const months = data.map(item => new Date(`${item.month}-01T00:00:00Z`))
  const commissions = data.map(item =>
    Number(item.bookings_without_commission) > 0
      && Number(item.bookings_without_commission) === Number(item.confirmed_bookings)
      ? null
      : Number(item.platform_commission_minor) / unit
  )

  chartInstance = new Chart(canvas, {
    type: 'bar',
    data: {
      labels: months.map(month => monthFormat.format(month)),
      datasets: [
        {
          label: 'Volume réservé',
          data: data.map(item => Number(item.booking_amount_minor) / unit),
          backgroundColor: '#f0bc39',
          borderRadius: 5,
          maxBarThickness: 26
        },
        {
          label: 'Commissions prévues',
          data: commissions,
          backgroundColor: '#464a40',
          borderRadius: 5,
          maxBarThickness: 26
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 250 },
      interaction: { intersect: false, mode: 'index' },
      plugins: {
        legend: {
          position: 'bottom',
          labels: { color: '#474a40', usePointStyle: true, boxWidth: 8, padding: 18 }
        },
        tooltip: {
          callbacks: {
            title: ([item]) => fullMonthFormat.format(months[item.dataIndex]),
            label: item => `${item.dataset.label} : ${formatMoney(item.parsed.y, selected)}`
          }
        }
      },
      scales: {
        x: { grid: { display: false }, ticks: { color: '#595c52', maxRotation: 0 } },
        y: {
          beginAtZero: true,
          grid: { color: '#ecece4' },
          ticks: { color: '#595c52', maxTicksLimit: 5, callback: value => numberFormat.format(value) }
        }
      }
    }
  })
}, { flush: 'post' })

onBeforeUnmount(() => chartInstance?.destroy())
</script>

<style scoped>
.overview-grid, .dashboard-grid { display: grid; gap: clamp(1rem, 2vw, 1.5rem); }
.overview-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.dashboard-grid { grid-template-columns: minmax(0, 1.75fr) minmax(0, 1fr); align-items: start; }

.overview-card { display: flex; align-items: start; gap: .85rem; padding: clamp(1rem, 1.8vw, 1.35rem); }
.overview-icon, .recent-icon {
  display: grid;
  flex: 0 0 2.55rem;
  height: 2.55rem;
  place-items: center;
  border-radius: .7rem;
  background: #fff0b8;
  color: #634a00;
  font-size: 1.12rem;
}

.rental-tone .overview-icon { background: #e5eee1; color: #345240; }
.maintenance-tone .overview-icon { background: #fae9df; color: #7d3e2f; }
.overview-copy { min-width: 0; overflow-wrap: anywhere; }
.overview-copy h2 { margin: 0 0 .3rem; color: var(--muted); font-size: .9rem; font-weight: 650; }
.overview-value { margin: 0; font-size: clamp(1.7rem, 3vw, 2.45rem); font-weight: 800; line-height: 1.05; letter-spacing: -.045em; }
.overview-detail { margin: .4rem 0 0; color: var(--muted); font-size: .82rem; }

.dashboard-panel { padding: clamp(1rem, 2vw, 1.5rem); }
.panel-heading { display: flex; align-items: start; justify-content: space-between; gap: .6rem 1rem; margin-bottom: 1rem; }
.booking-panel .panel-heading { align-items: center; flex-wrap: wrap; }
.panel-heading h2 { margin: 0; font-size: 1.2rem; font-weight: 780; letter-spacing: -.03em; }
.currency-select { display: flex; align-items: center; gap: .55rem; }
.currency-select label { color: var(--muted); font-size: .82rem; font-weight: 650; }
.currency-select select { width: auto; min-height: 2.35rem; border-color: var(--line); background-color: #f7f7f2; font-weight: 700; }
.currency-select select:focus { border-color: #927217; box-shadow: none; }

.booking-metrics {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  margin: 0;
  padding: .85rem 0;
  border-radius: .75rem;
  background: #f5f5ee;
}

.booking-metrics > div { min-width: 0; padding-inline: clamp(.65rem, 1.2vw, 1rem); }
.booking-metrics > div + div { border-left: 1px solid var(--line); }
.booking-metrics dt { color: var(--muted); font-size: .78rem; font-weight: 650; }
.booking-metrics dd {
  margin: .28rem 0 0;
  font-size: clamp(1rem, 1.65vw, 1.42rem);
  font-weight: 800;
  letter-spacing: -.025em;
  overflow-wrap: anywhere;
}

.commission-note {
  display: flex;
  gap: .55rem;
  margin: .85rem 0 0;
  color: #5e4d22;
  font-size: .8rem;
}

.monthly-bookings { margin-top: 1.3rem; }
.monthly-bookings h3 { margin: 0 0 .65rem; font-size: .95rem; font-weight: 750; }
.chart-frame { position: relative; height: clamp(15rem, 25vw, 19rem); overflow: clip; }

.all-rentals {
  display: inline-flex;
  align-items: center;
  gap: .35rem;
  margin-top: .35rem;
  color: #654b0c;
  font-size: .82rem;
  font-weight: 700;
  text-underline-offset: .2em;
}

.all-rentals:hover { color: var(--ink); }
.recent-icon { background: #f2f2eb; color: #535847; }
.ending-icon, .rental-status.ending-date { background: #fff0bd; color: #634a00; }
.ending-period, .ending-state { margin: .35rem 0 0; color: var(--muted); font-size: .85rem; }
.recent-list { margin: 0; padding: 0; list-style: none; }
.recent-list li { border-top: 1px solid var(--line); }
.recent-rental {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: start;
  gap: .35rem .65rem;
  padding: .85rem .15rem;
  color: inherit;
  text-decoration: none;
}

.recent-rental:hover { background: #f8f8f3; color: inherit; }
.recent-rental:hover strong { text-decoration: underline; text-underline-offset: .16em; }
.ending-rental { grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; }
.ending-date { white-space: nowrap; }
.recent-rental-main { display: grid; min-width: 0; gap: .15rem; overflow-wrap: anywhere; }
.recent-rental-main strong { font-size: .9rem; }
.recent-rental-main span, .rental-date { color: var(--muted); font-size: .8rem; }
.rental-date { display: flex; align-items: baseline; gap: .35rem; overflow-wrap: anywhere; }
.rental-arrow { justify-self: end; align-self: center; color: var(--muted); font-size: .75rem; }
.rental-status { justify-self: end; font-size: .7rem; }

.panel-state {
  display: grid;
  min-height: 10rem;
  place-content: center;
  gap: .35rem;
  padding: 1rem;
  border: 1px dashed var(--line);
  border-radius: .75rem;
  background: #fafaf6;
  color: var(--muted);
  font-size: .88rem;
  text-align: center;
}
.panel-state p { margin: 0; }
.recent-state .bi { font-size: 1.35rem; }

@media (max-width: 1199.98px) {
  .dashboard-grid { grid-template-columns: minmax(0, 1fr); }
}

@media (max-width: 575.98px) {
  .overview-grid { grid-template-columns: minmax(0, 1fr); }
  .overview-card { align-items: center; }
  .booking-metrics { grid-template-columns: minmax(0, 1fr); padding: 0 .75rem; }
  .booking-metrics > div { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; padding: .6rem 0; }
  .booking-metrics > div + div { border-top: 1px solid var(--line); border-left: 0; }
  .booking-metrics dd { margin: 0; text-align: right; }
}
</style>
