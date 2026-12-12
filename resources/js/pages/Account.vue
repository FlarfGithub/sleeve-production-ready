<script setup lang="ts">
import Auth from './Auth.vue';
defineProps<{ email: string; mfaEnabled: boolean }>();
</script>

<template>
  <Auth mode="account" :email="email" :mfa-enabled="mfaEnabled" />
</template>
