<span class="inline-flex shrink-0 items-center {display.textClass} {extraClass}" title={display.label}>
  <svg
    xmlns="http://www.w3.org/2000/svg"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
    class="size-full"
    aria-hidden="true"
  >
    {#each display.iconPaths as path}
      <path d={path} />
    {/each}
  </svg>
  {#if !hideLabel}
    <span class="sr-only">{display.label}</span>
  {/if}
</span>

<script lang="ts">
  import type { MediaStatus } from '../lib/api.js';
  import { STATUS_DISPLAY } from '../lib/display.js';

  let {
    status,
    extraClass = 'size-3.5',
    hideLabel = false,
  }: {
    status: MediaStatus;
    extraClass?: string;
    hideLabel?: boolean;
  } = $props();

  const display = $derived(STATUS_DISPLAY[status]);
</script>
