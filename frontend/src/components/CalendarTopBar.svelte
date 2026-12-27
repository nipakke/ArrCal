<nav class="grid grid-cols-3 items-center mb-6 gap-2" aria-label="Calendar navigation">
  <div class="join join-horizontal justify-self-start">
    <button
      type="button"
      class="join-item btn btn-sm"
      onclick={() => onMonthChange(prevMonth)}
      disabled={!canPrev}
      aria-label="Previous month"
    >
      ← Prev
    </button>
    <button
      type="button"
      class="join-item btn btn-sm"
      class:btn-active={isTodayMonth}
      onclick={goToToday}
    >
      Today
    </button>
    <button
      type="button"
      class="join-item btn btn-sm"
      onclick={() => onMonthChange(nextMonth)}
      disabled={!canNext}
      aria-label="Next month"
    >
      Next →
    </button>
  </div>

  <div class="text-center leading-tight min-w-0">
    <span class="block text-lg font-semibold truncate">{monthName}</span>
    {#if updatedAtLabel}
      <span class="block text-[11px] opacity-60 truncate">Updated {updatedAtLabel}</span>
    {/if}
  </div>

  <div class="justify-self-end flex items-center gap-1">
    <button
      type="button"
      class="btn btn-sm btn-ghost btn-square"
      onclick={onRefresh}
      disabled={refreshing}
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
    <SettingsDropdown {settings} {radarrInstances} {sonarrInstances} onchange={onSettingsChange} />
  </div>
</nav>

<script lang="ts">
  import type { ServiceStatus } from '../lib/api.js';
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
    onMonthChange: (month: string) => void;
    onRefresh: () => void;
    onSettingsChange: (s: Settings) => void;
  } = $props();

  function goToToday() {
    const d = new Date();
    onMonthChange(`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`);
  }
</script>
