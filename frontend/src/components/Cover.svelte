<span
  class="relative block shrink-0 aspect-[2/3] overflow-hidden rounded-sm bg-base-300/60 {className}"
>
  {#if showImage}
    <img
      src={coverUrl}
      alt=""
      loading="lazy"
      class="size-full object-cover"
      onerror={() => (failedUrl = coverUrl)}
    />
  {:else}
    <svg
      xmlns="http://www.w3.org/2000/svg"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      stroke-width="1.5"
      stroke-linecap="round"
      stroke-linejoin="round"
      class="size-full p-1 text-base-content/25"
      aria-hidden="true"
    >
      <rect x="5" y="3" width="14" height="18" rx="1.5" />
      <path d="M9 8h6M9 12h6M9 16h3" />
    </svg>
  {/if}
  <StatusIcon
    {status}
    extraClass="absolute top-0.5 left-0.5 size-4.5 p-0.5 rounded-full bg-base-100/90"
  />
</span>

<script lang="ts">
  import type { MediaStatus } from '../lib/api.js';
  import StatusIcon from './StatusIcon.svelte';

  let {
    coverUrl,
    status,
    class: className = '',
  }: {
    coverUrl: string | null;
    status: MediaStatus;
    class?: string;
  } = $props();

  let failedUrl = $state<string | null>(null);
  let showImage = $derived(
    coverUrl !== null && coverUrl !== '' && failedUrl !== coverUrl,
  );
</script>
