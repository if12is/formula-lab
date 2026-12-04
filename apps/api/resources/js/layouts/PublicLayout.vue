<script setup>
/**
 * The layout of the public pages (the landing page): no sidebar, no breadcrumbs, no assistant. The page brings its own top bar; this only gives it
 * the canvas and the text colour of the theme, and a landmark to skip to.
 */
</script>

<template>
    <div class="min-h-dvh bg-canvas text-ink">
        <slot />
    </div>
</template>
