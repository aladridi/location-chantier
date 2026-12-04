<template>
  <main class="management-page" :class="{ 'personal-page': firstEquipment }">
    <header :class="firstEquipment ? 'personal-heading' : 'management-heading'">
      <h1>{{ isEdit ? 'Modifier l’équipement' : firstEquipment ? 'Proposer du matériel' : 'Nouvel équipement' }}</h1>
      <router-link :to="{ name: firstEquipment ? 'account' : 'equipment' }" class="management-button">
        <i class="bi bi-arrow-left" aria-hidden="true"></i> {{ firstEquipment ? 'Mon compte' : 'Mes équipements' }}
      </router-link>
    </header>
    <p v-if="errors.general" class="alert alert-danger" role="alert">{{ errors.general }}</p>

    <div class="equipment-form-layout" :class="{ 'has-photos': isEdit }">
      <section class="management-panel management-section equipment-details" aria-labelledby="equipment-details-title">
        <h2 id="equipment-details-title" class="management-section-title">Détails du matériel</h2>
        <form @submit.prevent="saveEquipment">
          <div class="row g-3">
            <div class="col-sm-6">
              <label for="name" class="form-label">Nom *</label>
              <input
                  type="text"
                  class="form-control"
                  id="name"
                  v-model="form.name"
                  required
                  :class="{ 'is-invalid': errors.name }"
              >
              <div class="invalid-feedback" v-if="errors.name">{{ errors.name }}</div>
            </div>

            <div class="col-sm-6">
              <label for="category" class="form-label">Catégorie *</label>
              <select
                  class="form-select"
                  id="category"
                  v-model="form.category"
                  required
                  :class="{ 'is-invalid': errors.category }"
              >
                <option value="">Sélectionner une catégorie</option>
                <option
                    v-for="cat in categories"
                    :key="cat.id"
                    :value="cat.slug"
                >
                  {{ cat.name }}{{ cat.daily_rate_multiplier && cat.daily_rate_multiplier !== 1 ? ` (×${cat.daily_rate_multiplier})` : '' }}
                </option>
              </select>
              <div class="invalid-feedback" v-if="errors.category">{{ errors.category }}</div>
            </div>

            <div class="col-sm-6">
              <label for="daily_rate" class="form-label">Prix journalier *</label>
              <input
                  type="number"
                  class="form-control"
                  id="daily_rate"
                  v-model.number="form.daily_rate"
                  :step="form.currency === 'TND' ? '0.001' : '0.01'"
                  min="0"
                  required
                  :class="{ 'is-invalid': errors.daily_rate }"
              >
              <div class="invalid-feedback" v-if="errors.daily_rate">{{ errors.daily_rate }}</div>
            </div>

            <div class="col-sm-6">
              <label for="currency" class="form-label">Devise du tarif</label>
              <select id="currency" v-model="form.currency" class="form-select"
                      @change="form.daily_rate = ''">
                <option value="TND">Dinar tunisien (TND)</option>
                <option value="EUR">Euro (EUR)</option>
              </select>
            </div>

            <div class="col-sm-6">
              <label for="available" class="form-label">Disponibilité</label>
              <select class="form-select" id="available" v-model="form.available">
                <option :value="true">Disponible</option>
                <option :value="false">Loué</option>
              </select>
            </div>

            <div class="col-sm-6">
              <label for="serial_number" class="form-label">Numéro de série</label>
              <input
                  type="text"
                  class="form-control"
                  id="serial_number"
                  v-model="form.serial_number"
                  placeholder="Optionnel"
              >
            </div>

            <div class="col-12">
              <p class="equipment-form-note">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                <span>Le tarif affiché est calculé à partir du prix journalier et du multiplicateur de la catégorie.
                  <strong v-if="selectedCategory && selectedCategory.daily_rate_multiplier && selectedCategory.daily_rate_multiplier !== 1">
                    Multiplicateur ×{{ selectedCategory.daily_rate_multiplier }}.
                  </strong>
                </span>
              </p>
            </div>

            <div class="col-12 equipment-form-actions">
              <button type="submit" class="management-action" :disabled="saving">
                <span v-if="saving" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                {{ isEdit ? 'Enregistrer les modifications' : 'Créer l’équipement' }}
              </button>
              <router-link :to="{ name: firstEquipment ? 'account' : 'equipment' }" class="management-button">Annuler</router-link>
            </div>
          </div>
        </form>
      </section>

      <section v-if="isEdit" class="management-panel management-section equipment-photos" aria-labelledby="equipment-photos-title">
        <div class="equipment-photo-heading">
          <h2 id="equipment-photos-title" class="management-section-title">Photos</h2>
          <span>{{ images.length }} {{ images.length === 1 ? 'photo' : 'photos' }}</span>
        </div>
        <div class="drop-zone"
             @dragover.prevent="dragover = true"
             @dragleave.prevent="dragover = false"
             @drop.prevent="handleDrop"
             :class="{ 'drop-zone-active': dragover }">
          <i class="bi bi-cloud-upload" aria-hidden="true"></i>
          <p>Glissez vos photos ici ou sélectionnez vos fichiers. 5 Mo maximum par image.</p>
          <input type="file"
                 ref="singleImageInput"
                 accept="image/*"
                 @change="uploadSingleImage"
                 class="d-none">
          <button type="button" class="management-button" :disabled="uploading" @click="triggerSingleUpload">
            Choisir un fichier
          </button>
          <input type="file"
                 ref="multipleImageInput"
                 accept="image/*"
                 multiple
                 @change="uploadMultipleImages"
                 class="d-none">
          <button type="button" class="multiple-photos" :disabled="uploading" @click="triggerMultipleUpload">
            Choisir plusieurs fichiers
          </button>
        </div>

        <div v-if="images.length > 0" class="mt-3">
          <div class="row g-2">
            <div v-for="(image, index) in images" :key="image.id || index" class="col-6">
              <div class="image-card" :class="{ 'main-image': image.is_main }">
                <img v-if="getImageUrl(image)" :src="getImageUrl(image)" :alt="image.alt_text || `Photo ${index + 1} de l’équipement`" loading="lazy">
                <div class="image-actions">
                  <span v-if="image.is_main" class="main-badge">Principale</span>
                  <button type="button" class="photo-button"
                          @click="toggleMainImage(image.id)"
                          v-if="!image.is_main"
                          :aria-label="`Définir la photo ${index + 1} comme principale`" title="Définir comme photo principale">
                    <i class="bi bi-star" aria-hidden="true"></i>
                  </button>
                  <button type="button" class="photo-button photo-delete"
                          @click="removeImage(image.id)"
                          :aria-label="`Supprimer la photo ${index + 1}`" title="Supprimer la photo">
                    <i class="bi bi-trash" aria-hidden="true"></i>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div v-if="uploading" class="mt-3">
          <div class="progress" role="progressbar" aria-label="Ajout de photos" :aria-valuenow="uploadProgress" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-bar progress-bar-striped progress-bar-animated"
                 :style="{ width: uploadProgress + '%' }"></div>
          </div>
          <small class="text-muted" role="status">{{ uploadMessage }}</small>
        </div>
      </section>
      <EquipmentListingForm v-if="canPublish" :key="route.params.id" class="equipment-listing" :equipment-id="route.params.id" />
    </div>
  </main>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import EquipmentListingForm from './EquipmentListingForm.vue'
import { useRoute, useRouter } from 'vue-router'
import { useEquipmentStore } from '../stores/equipment'
import { useCategoryStore } from '../stores/category'
import { useAuthStore } from '../stores/auth'

const route = useRoute()
const router = useRouter()
const equipmentStore = useEquipmentStore()
const categoryStore = useCategoryStore()
const authStore = useAuthStore()

const isEdit = computed(() => !!route.params.id)
const firstEquipment = computed(() => !isEdit.value && !authStore.managesEquipment)
const saving = ref(false)
const uploading = ref(false)
const uploadProgress = ref(0)
const uploadMessage = ref('')
const dragover = ref(false)
const errors = ref({})
const images = ref([])
const canPublish = ref(false)

// ✅ Déclaration des refs pour les inputs
const singleImageInput = ref(null)
const multipleImageInput = ref(null)

const form = ref({
  name: '',
  category: '',
  daily_rate: 0,
  currency: 'TND',
  available: true,
  serial_number: ''
})

const categories = computed(() => categoryStore.categories)
const selectedCategory = computed(() => {
  return categories.value.find(c => c.slug === form.value.category)
})

// ✅ Fonctions pour déclencher les uploads
const triggerSingleUpload = () => {
  if (singleImageInput.value) {
    singleImageInput.value.click()
  }
}

const triggerMultipleUpload = () => {
  if (multipleImageInput.value) {
    multipleImageInput.value.click()
  }
}

// ✅ Récupérer l'URL de l'image
const getImageUrl = (image) => {
  return image.urls?.thumbnail || image.url
}

const loadEquipment = async () => {
  try {
    const item = await equipmentStore.fetchOne(route.params.id)
    canPublish.value = item.can_publish
    form.value = {
      name: item.name,
      category: item.category,
      daily_rate: item.daily_rate,
      currency: item.currency,
      available: item.available,
      serial_number: item.serial_number || ''
    }
  } catch {
    await router.replace({ name: 'equipment' })
  }
}

const loadImages = async () => {
  try {
    const data = await equipmentStore.fetchImages(parseInt(route.params.id))
    images.value = data.images || []
  } catch (error) {
    console.error('Erreur chargement images:', error)
  }
}

watch(() => route.params.id, async (id) => {
  canPublish.value = false
  images.value = []
  if (id) {
    await loadEquipment()
    await loadImages()
  }
}, { immediate: true })
categoryStore.fetchActive()

const uploadSingleImage = async (event) => {
  const file = event.target.files[0]
  if (!file) return
  await uploadImage(file)
  event.target.value = ''
}

const handleDrop = async (event) => {
  dragover.value = false
  if (uploading.value) return

  const files = Array.from(event.dataTransfer.files)
  if (files.length > 0) {
    if (files.length === 1) {
      await uploadImage(files[0])
    } else {
      await uploadMultipleImagesEvent(files)
    }
  }
}

const uploadImage = async (file) => {
  const maxSize = 5 * 1024 * 1024
  if (file.size > maxSize) {
    alert('L\'image dépasse 5MB')
    return
  }

  uploading.value = true
  uploadProgress.value = 0
  uploadMessage.value = 'Upload en cours...'

  const interval = setInterval(() => {
    if (uploadProgress.value < 90) {
      uploadProgress.value += 10
    }
  }, 200)

  try {
    const response = await equipmentStore.uploadImage(parseInt(route.params.id), file)
    uploadProgress.value = 100
    uploadMessage.value = 'Upload terminé !'

    if (response.data) {
      images.value.push(response.data)
    }

    setTimeout(() => {
      uploadProgress.value = 0
      uploadMessage.value = ''
      uploading.value = false
    }, 1000)

  } catch (error) {
    uploadMessage.value = 'Erreur: ' + (error.message || 'Upload failed')
    setTimeout(() => {
      uploadMessage.value = ''
      uploading.value = false
    }, 3000)
  } finally {
    clearInterval(interval)
  }
}

const uploadMultipleImages = async (event) => {
  const files = Array.from(event.target.files)
  if (files.length === 0) return
  await uploadMultipleImagesEvent(files)
  event.target.value = ''
}

const uploadMultipleImagesEvent = async (files) => {
  const maxSize = 5 * 1024 * 1024
  const validFiles = files.filter(f => f.size <= maxSize)

  if (validFiles.length !== files.length) {
    alert('Certaines images dépassent 5MB')
  }

  if (validFiles.length === 0) return

  uploading.value = true
  uploadProgress.value = 0
  uploadMessage.value = `Upload de ${validFiles.length} images...`

  try {
    let uploaded = 0
    for (const file of validFiles) {
      await equipmentStore.uploadImage(parseInt(route.params.id), file)
      uploaded++
      uploadProgress.value = Math.round((uploaded / validFiles.length) * 100)
      uploadMessage.value = `Upload ${uploaded}/${validFiles.length} images...`
    }

    uploadMessage.value = 'Tous les uploads terminés !'
    await loadImages()

    setTimeout(() => {
      uploadProgress.value = 0
      uploadMessage.value = ''
      uploading.value = false
    }, 1000)

  } catch (error) {
    uploadMessage.value = 'Erreur: ' + (error.message || 'Upload failed')
    setTimeout(() => {
      uploadMessage.value = ''
      uploading.value = false
    }, 3000)
  }
}

const removeImage = async (imageId) => {
  if (!confirm('Supprimer cette image ?')) return

  try {
    await equipmentStore.deleteImage(parseInt(route.params.id), imageId)
    images.value = images.value.filter(img => img.id !== imageId)
  } catch (error) {
    alert('Erreur lors de la suppression')
  }
}

const toggleMainImage = async (imageId) => {
  try {
    await equipmentStore.setMainImage(parseInt(route.params.id), imageId)
    images.value = images.value.map(img => ({
      ...img,
      is_main: img.id === imageId
    }))
  } catch (error) {
    alert('Erreur lors de la mise à jour')
  }
}

const saveEquipment = async () => {
  errors.value = {}
  saving.value = true

  try {
    let response
    if (isEdit.value) {
      response = await equipmentStore.update(parseInt(route.params.id), form.value)
    } else {
      response = await equipmentStore.create(form.value)
      if (response.data.id) {
        router.push(`/equipment/${response.data.id}/edit`)
        return
      }
    }
    router.push('/equipment')
  } catch (error) {
    if (error.response?.data?.errors) {
      errors.value = error.response.data.errors
    } else {
      errors.value = { general: error.response?.data?.error || error.message || 'Une erreur est survenue' }
    }
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
.equipment-form-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-items: start;
  gap: clamp(1rem, 2vw, 1.5rem);
}
.equipment-form-layout:not(.has-photos) { width: min(100%, 54rem); }

.equipment-form-note {
  display: flex;
  gap: .55rem;
  margin: 0;
  padding: .8rem;
  border-radius: .65rem;
  background: #fff6d8;
  color: #5e4d22;
  font-size: .85rem;
}
.equipment-form-actions { display: flex; flex-wrap: wrap; gap: .55rem; }
.equipment-photo-heading { display: flex; align-items: baseline; justify-content: space-between; gap: .5rem; }
.equipment-photo-heading span { color: var(--muted); font-size: .82rem; }

.drop-zone {
  display: grid;
  justify-items: center;
  gap: .55rem;
  padding: 1rem .75rem;
  border: 1px dashed #bbbeb1;
  border-radius: .75rem;
  background: #fafaf6;
  color: var(--muted);
  font-size: .85rem;
  text-align: center;
}
.drop-zone > i { color: #725716; font-size: 1.45rem; }
.drop-zone p { margin: 0 0 .2rem; }
.drop-zone-active { border-color: #927217; background: #fff6d8; }
.multiple-photos { padding: .35rem; border: 0; background: transparent; color: #654b0c; font-weight: 700; text-decoration: underline; text-underline-offset: .15em; }

.image-card { border: 1px solid var(--line); border-radius: .65rem; background: #fafaf6; }
.image-card.main-image { border-color: #c39b28; }
.image-card img { display: block; width: 100%; aspect-ratio: 4 / 3; padding: .25rem; object-fit: contain; }
.image-actions { display: flex; align-items: center; justify-content: end; flex-wrap: wrap; gap: .3rem; padding: .35rem; }
.main-badge { margin-right: auto; padding: .18rem .35rem; border-radius: .35rem; background: #fff0bd; color: #634a00; font-size: .7rem; font-weight: 700; }
.photo-button { display: grid; width: 2rem; height: 2rem; place-items: center; padding: 0; border: 0; border-radius: .35rem; background: #f0eee3; color: #544510; }
.photo-button:hover { background: #fff0b8; }
.photo-delete { color: #8d3931; }
.photo-delete:hover { background: #fae9df; }
.progress { height: .55rem; }
.progress-bar { background-color: #987324; }

@media (min-width: 992px) {
  .equipment-form-layout.has-photos { grid-template-columns: minmax(0, 1.75fr) minmax(0, 1fr); grid-template-areas: 'details photos' 'listing photos'; }
  .equipment-details { grid-area: details; }
  .equipment-photos { grid-area: photos; }
  .equipment-listing { grid-area: listing; }
  .equipment-form-layout:not(.has-photos) .equipment-details { grid-area: auto; }
}
</style>
