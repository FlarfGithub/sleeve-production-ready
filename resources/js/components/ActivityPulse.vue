<template>
  <span class="activity-pulse" role="status">
    <span aria-hidden="true"><i v-for="n in 7" :key="n" :style="{animationDelay: (-n * .17)+'s'}" /></span>
    <slot />
  </span>
</template>

<style scoped>
.activity-pulse,.activity-pulse span { display:inline-flex;align-items:center;gap:10px }
.activity-pulse { font-size:13px;font-weight:700;line-height:1.5;overflow-wrap:anywhere }
.activity-pulse span { height:22px;gap:3px;flex:none }
i { background:currentColor;width:3px;border-radius:3px;height:18px;animation:pulse .74s ease-in-out infinite alternate }
i:nth-child(even) { height:12px }
@keyframes pulse { from { transform:scaleY(.22);opacity:.52 } to { transform:scaleY(1) } }
</style>
