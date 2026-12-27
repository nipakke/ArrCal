<div class="min-h-screen flex flex-col px-4 md:px-8 max-w-7xl mx-auto">
  <!-- Header -->
  <header class="flex items-center justify-between mb-6 pt-4 pb-2">
    <h1 class="text-2xl font-bold">ArrCal</h1>
    <div class="flex items-center gap-4">
      <!-- Service status (hidden until services are known) -->
      {#if services !== null && services.length > 0}
        <div class="flex items-center gap-3 text-xs opacity-60">
          {#each sonarrInstances as inst}
            <span class="flex items-center gap-1">
              <span
                class="inline-block w-2 h-2 rounded-full {inst.error ? 'bg-error' : inst.enabled ? 'bg-success' : 'bg-base-300'}"
                aria-hidden="true"
              ></span>
              {inst.label ?? 'Sonarr'}
              <span class="sr-only">{inst.error ? 'error' : inst.enabled ? 'enabled' : 'disabled'}</span>
            </span>
          {/each}
          {#each radarrInstances as inst}
            <span class="flex items-center gap-1">
              <span
                class="inline-block w-2 h-2 rounded-full {inst.error ? 'bg-error' : inst.enabled ? 'bg-success' : 'bg-base-300'}"
                aria-hidden="true"
              ></span>
              {inst.label ?? 'Radarr'}
              <span class="sr-only">{inst.error ? 'error' : inst.enabled ? 'enabled' : 'disabled'}</span>
            </span>
          {/each}
        </div>
      {/if}
    </div>
  </header>

  <CalendarTopBar
    {prevMonth}
    {nextMonth}
    {monthName}
    settings={settings.value}
    {radarrInstances}
    {sonarrInstances}
    isTodayMonth={currentMonth === today.slice(0, 7)}
    onMonthChange={handleMonthChange}
    onSettingsChange={handleSettingsChange}
  />

  <!-- Service warnings -->
  {#each errors as err}
    <div class="alert alert-error mb-2">
      <span class="flex items-center gap-2">
        <span class="inline-block w-2 h-2 rounded-full bg-error shrink-0"></span>
        {err.label ?? err.id}: {err.error}
        {#if err.fetchedAt}
          <span class="opacity-80">showing data from {formatFetchedAt(err.fetchedAt, today)}</span>
        {/if}
      </span>
    </div>
  {/each}

  <!-- Error banner (total failure) -->
  {#if query.isError}
    <div class="alert alert-error mb-4">
      <span>{query.error?.message ?? 'Failed to load calendar'}</span>
      <button onclick={retry} class="btn btn-sm btn-ghost">Retry</button>
    </div>
  {/if}

  {#if query.isLoading}
    <div class="flex items-center gap-2 text-sm opacity-60 mb-2" role="status">
      <span class="loading loading-spinner loading-xs"></span>
      Loading…
    </div>
  {/if}

  <!-- Empty state: no services configured -->
  {#if noServices}
    <div class="flex flex-col items-center justify-center py-24 text-center">
      <svg class="w-16 h-16 mb-4 opacity-20" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1">
        <rect x="3" y="4" width="18" height="16" rx="2" />
        <path d="M8 2v4M16 2v4M3 10h18" />
        <circle cx="12" cy="15" r="2" />
      </svg>
      <h2 class="text-xl font-semibold mb-2">No media services configured</h2>
      <p class="text-sm opacity-50 max-w-md leading-relaxed">
        Set at least one of <code class="font-mono font-semibold">RADARR_URL</code> +
        <code class="font-mono font-semibold">RADARR_API_KEY</code> or
        <code class="font-mono font-semibold">SONARR_URL</code> +
        <code class="font-mono font-semibold">SONARR_API_KEY</code> in your
        environment variables to get started.
      </p>
    </div>
  {:else}
    <!-- Calendar / Agenda (the agenda would claim "no entries" before data arrives) -->
    {#if settings.value.view === 'month'}
      <CalendarGrid
        {cells}
        {today}
        {currentMonth}
        services={serviceList}
      />
    {:else if query.data}
      <AgendaView
        {cells}
        {today}
        services={serviceList}
      />
    {/if}

    <!-- Legend -->
    <div class="mt-4 space-y-1.5 text-sm">
    <div class="flex items-center gap-8">
      <span class="font-semibold opacity-70 w-16 shrink-0">Source:</span>
      <div class="flex items-center gap-8 flex-wrap">
        {#each sonarrInstances as inst, i}
          <span class="flex items-center gap-1.5">
            <span class="inline-block w-0 h-4 border-l-[3px] {sourceColor('sonarr', i, 'legend')}"></span>
            {inst.label ?? 'Sonarr'}
          </span>
        {/each}
        {#each radarrInstances as inst, i}
          <span class="flex items-center gap-1.5">
            <span class="inline-block w-0 h-4 border-l-[3px] {sourceColor('radarr', i, 'legend')}"></span>
            {inst.label ?? 'Radarr'}
          </span>
        {/each}
      </div>
    </div>
    <div class="flex items-center gap-8">
      <span class="font-semibold opacity-70 w-16 shrink-0">Status:</span>
      <div class="flex items-center gap-6">
        <span class="flex items-center gap-1.5">
          <span class="inline-block w-0 h-4 border-l-[3px] border-l-success"></span>
          Downloaded
        </span>
        <span class="flex items-center gap-1.5">
          <span class="inline-block w-0 h-4 border-l-[3px] border-l-error"></span>
          Missing
        </span>
        <span class="flex items-center gap-1.5">
          <span class="inline-block w-0 h-4 border-l-[3px] border-l-info"></span>
          Upcoming
        </span>
      </div>
    </div>
  </div>
{/if}
</div>

<script lang="ts">
  import { createQuery } from '@tanstack/svelte-query';
  import {
    fetchCalendar,
    type CalendarEntry,
    type ServiceStatus,
  } from '../lib/api.js';
  import { formatLocalDate } from '../lib/calendar.js';
  import { buildCalendarGrid, type CalendarCell } from '../lib/grid.js';
  import {
    DEFAULT_SETTINGS,
    normalizeSettings,
    type ServiceFilter,
    type Settings,
    type StatusFilter,
  } from '../lib/settings.js';
  import { sourceColor } from '../lib/sourceColor.js';
  import { useLocalStorage } from '../lib/useLocalStorage.svelte.js';
  import { useToday } from '../lib/useToday.svelte.js';
  import AgendaView from './AgendaView.svelte';
  import CalendarGrid from './CalendarGrid.svelte';
  import CalendarTopBar from './CalendarTopBar.svelte';

  const todayState = useToday();
  let today = $derived(todayState.value);
  // null follows today, so an open tab moves to the new month by itself.
  let selectedMonth = $state<string | null>(null);
  let currentMonth = $derived(selectedMonth ?? today.slice(0, 7));

  let settings = useLocalStorage<Settings>('arrcal:settings', DEFAULT_SETTINGS, normalizeSettings);

  function shiftMonth(base: string, delta: number): string {
    const [year, month] = base.split('-').map(Number);
    const d = new Date(year, month - 1 + delta, 1);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
  }

  let prevMonth = $derived(shiftMonth(currentMonth, -1));
  let nextMonth = $derived(shiftMonth(currentMonth, +1));

  // Kept across months, so known instance errors stay visible while another month loads.
  let lastServices = $state.raw<ServiceStatus[] | null>(null);

  const query = createQuery(() => ({
    queryKey: ['calendar', currentMonth] as const,
    queryFn: async ({ queryKey, signal }) => {
      const response = await fetchCalendar(queryKey[1], signal);
      lastServices = response.services;
      return response;
    },
    refetchInterval: ({ state }) => {
      const current = state.status === 'success' ? state.data?.services : undefined;
      const refreshing = (current ?? []).some((inst) => inst.refreshing);
      return refreshing ? 2_000 : 5 * 60 * 1000;
    },
  }));

  let services = $derived(query.data?.services ?? lastServices);
  let serviceList = $derived<ServiceStatus[]>(services ?? []);
  let radarrInstances = $derived(serviceList.filter((instance) => instance.type === 'radarr'));
  let sonarrInstances = $derived(serviceList.filter((instance) => instance.type === 'sonarr'));

  let errors = $derived<
    { id: string; label: string | null; error: string; fetchedAt: string | null }[]
  >(
    serviceList
      .filter((inst): inst is ServiceStatus & { error: string } => inst.error !== null)
      .map((inst) => ({
        id: inst.id,
        label: inst.label,
        error: inst.error,
        fetchedAt: query.data ? inst.fetchedAt : null,
      })),
  );

  function formatFetchedAt(fetchedAt: string, todayValue: string): string {
    const date = new Date(fetchedAt);
    if (Number.isNaN(date.getTime())) return fetchedAt;

    const time = `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
    const localDate = formatLocalDate(date);
    return localDate === todayValue ? time : `${localDate} ${time}`;
  }

  let noServices = $derived(services !== null && services.length === 0);

  $effect(() => {
    const service = settings.value.service;
    if (service === 'all' || services === null) return;

    if (!services.some((instance) => instance.id === service)) {
      settings.value = { ...settings.value, service: 'all' };
    }
  });

  let monthName = $derived(
    new Date(currentMonth + '-01T00:00:00').toLocaleDateString('en-US', { year: 'numeric', month: 'long' })
  );

  function entryMatchesFilter(e: CalendarEntry, f: { service: ServiceFilter; status: StatusFilter }): boolean {
    if (f.service !== 'all' && e.instanceId !== f.service) return false;
    if (f.status !== 'all' && e.status !== f.status) return false;
    return true;
  }

  let entries = $derived(query.data?.entries ?? []);
  let visibleEntries = $derived<CalendarEntry[]>(
    settings.value.service === 'all' && settings.value.status === 'all'
      ? entries
      : entries.filter((e) => entryMatchesFilter(e, settings.value)),
  );
  let cells = $derived<CalendarCell[]>(buildCalendarGrid(currentMonth, visibleEntries));

  function handleMonthChange(month: string) {
    selectedMonth = month === today.slice(0, 7) ? null : month;
  }

  function handleSettingsChange(s: Settings) {
    settings.value = s;
  }

  function retry() {
    void query.refetch();
  }
</script>
