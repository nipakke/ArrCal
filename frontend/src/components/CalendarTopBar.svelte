<nav
  class="flex flex-col gap-2 mb-6 md:grid md:grid-cols-3 md:items-center md:gap-2"
  aria-label="Calendar navigation"
>
  <div class="text-left leading-tight min-w-0 md:order-2 md:text-center">
    <span class="block text-lg font-semibold md:truncate">{monthName}</span>
    {#if updatedAtLabel}
      <span class="block text-[11px] opacity-60 md:truncate">Updated {updatedAtLabel}</span>
    {/if}
  </div>

  <div class="flex items-center justify-between gap-2 min-w-0 md:contents">
    <div class="join join-horizontal shrink-0 md:order-1">
      <button
        type="button"
        class={['join-item btn btn-sm max-md:px-2', !canPrev && 'btn-disabled']}
        onclick={() => onMonthChange(prevMonth)}
        aria-disabled={!canPrev}
        aria-label="Previous month"
      >
        <span class="hidden max-[379px]:inline" aria-hidden="true">←</span>
        <span class="max-[379px]:hidden">← Prev</span>
      </button>
      <button
        type="button"
        class={['join-item btn btn-sm max-md:px-2', isTodayMonth && 'btn-active']}
        onclick={goToToday}
      >
        Today
      </button>
      <button
        type="button"
        class={['join-item btn btn-sm max-md:px-2', !canNext && 'btn-disabled']}
        onclick={() => onMonthChange(nextMonth)}
        aria-disabled={!canNext}
        aria-label="Next month"
      >
        <span class="hidden max-[379px]:inline" aria-hidden="true">→</span>
        <span class="max-[379px]:hidden">Next →</span>
      </button>
    </div>

    <div class="flex items-center gap-1 min-w-0 md:order-3 md:justify-self-end">
      <button
        type="button"
        class={['btn btn-sm btn-ghost btn-square shrink-0', refreshing && 'btn-disabled']}
        onclick={onRefresh}
        aria-disabled={refreshing}
        aria-busy={refreshing}
        aria-label={refreshing ? 'Refreshing calendar' : 'Refresh calendar'}
        title={refreshing ? 'Refreshing…' : 'Refresh calendar'}
      >
        {#if refreshing}
          <span class="loading loading-spinner loading-xs" aria-hidden="true"></span>
        {:else}
          <svg
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            stroke-linejoin="round"
            class="size-4"
            aria-hidden="true"
          >
            <path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" />
            <path d="M3 3v5h5" />
            <path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16" />
            <path d="M16 16h5v5" />
          </svg>
        {/if}
      </button>
      <SettingsDropdown
        {settings}
        {radarrInstances}
        {sonarrInstances}
        {genre}
        {tag}
        {genres}
        {tags}
        {onGenreChange}
        {onTagChange}
        onchange={onSettingsChange}
      />
    </div>
  </div>
</nav>

<script lang="ts">
  import type { ServiceStatus } from '../lib/api.js';
  import { ALL_FILTER } from '../lib/filters.js';
  import type { Settings } from '../lib/settings.js';
  import SettingsDropdown from './SettingsDropdown.svelte';

  let {
    prevMonth,
    nextMonth,
    monthName,
    settings,
    radarrInstances = [],
    sonarrInstances = [],
    isTodayMonth = false,
    canPrev = true,
    canNext = true,
    updatedAtLabel = null,
    refreshing = false,
    genre = ALL_FILTER,
    tag = ALL_FILTER,
    genres = [],
    tags = [],
    onGenreChange,
    onTagChange,
    onMonthChange,
    onRefresh,
    onSettingsChange,
  }: {
    prevMonth: string;
    nextMonth: string;
    monthName: string;
    settings: Settings;
    radarrInstances?: ServiceStatus[];
    sonarrInstances?: ServiceStatus[];
    isTodayMonth?: boolean;
    canPrev?: boolean;
    canNext?: boolean;
    updatedAtLabel?: string | null;
    refreshing?: boolean;
    genre?: string;
    tag?: string;
    genres?: string[];
    tags?: string[];
    onGenreChange: (value: string) => void;
    onTagChange: (value: string) => void;
    onMonthChange: (month: string) => void;
    onRefresh: () => void;
    onSettingsChange: (patch: Partial<Settings>) => void;
  } = $props();

  function goToToday() {
    const d = new Date();
    onMonthChange(`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`);
  }
</script>
