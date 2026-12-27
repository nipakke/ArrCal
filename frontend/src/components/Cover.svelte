<span
  class="block shrink-0 aspect-[2/3] overflow-hidden rounded-sm bg-base-300/60 {className}"
  aria-hidden="true"
>
  {#if showImage}
    <img
      src={coverUrl}
      alt=""
      loading="lazy"
      decoding="async"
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
    >
      <rect x="5" y="3" width="14" height="18" rx="1.5" />
      <path d="M9 8h6M9 12h6M9 16h3" />
    </svg>
  {/if}
</span>

<script lang="ts">
  let {
    coverUrl,
    class: className = '',
  }: {
    coverUrl: string | null;
    class?: string;
  } = $props();

  let failedUrl = $state<string | null>(null);
  let showImage = $derived(
    coverUrl !== null && coverUrl !== '' && failedUrl !== coverUrl,
  );
</script>
