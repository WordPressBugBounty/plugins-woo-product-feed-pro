<script setup lang="ts">
import { onMounted } from 'vue';
import { storeToRefs } from 'pinia';
import { useFiltersStore } from '../stores/filtersStore';
import FilterSection from './sections/FilterSection.vue';
import Skeleton from './common/Skeleton.vue';
import MigrationNotice from './common/MigrationNotice.vue';
import { __ } from '@wordpress/i18n';

const store = useFiltersStore();
const { loading, migrationRan, error } = storeToRefs(store);

onMounted(async () => {
  // Get the feed ID that PHP loaded the page with, so the builder loads the feed that the form saves to.
  const feedId = document.getElementById('adt-edit-feed')?.dataset.feedId || '';

  // Load existing filters.
  await store.loadFilters(feedId);
});

const closeMigrationNotice = () => {
  migrationRan.value = false;
};
</script>

<template>
  <div class="adt-filters-builder adt-tw-max-w-7xl adt-tw-space-y-6">
    <!-- Loading State -->
    <template v-if="loading">
        <Skeleton type="title" width="10%" />
        <Skeleton type="card" :rows="1" :width="['100%']" />
        <Skeleton type="title" width="10%" />
        <Skeleton type="card" :rows="1" :width="['100%']" />
    </template>
    <template v-else>
      <div v-if="error" class="adt-load-error adt-tw-bg-red-50 adt-tw-border adt-tw-border-red-200 adt-tw-text-red-700 adt-tw-text-sm adt-tw-rounded-md adt-tw-p-3" role="alert">
        {{ __('The filters could not be loaded, so you cannot save them. Reload the page to try again.', 'woo-product-feed-pro') }}
      </div>
      <div v-if="migrationRan">
        <MigrationNotice type="filters" :closeMigrationNotice="closeMigrationNotice" />
      </div>
      <FilterSection type="include"/>
      <FilterSection type="exclude"/>
    </template>
  </div>
</template>

<style scoped lang="scss">
.adt-filters-builder {
  // Custom styles if needed
}
</style> 
