<svelte:window onpopstate={syncUrlState} onkeydown={handleGlobalKeydown} />

<div class="min-h-screen flex flex-col px-4 md:px-8 max-w-7xl mx-auto">
  <!-- Header -->
  <header class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 mb-6 pt-4 pb-2">
    <h1 class="text-2xl font-bold">ArrCal</h1>
    <div class="flex items-center gap-4 min-w-0">
      <!-- Service status (hidden until services are known) -->
      {#if services !== null && services.length > 0}
        <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs opacity-60">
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
    settings={effectiveSettings}
    {radarrInstances}
    {sonarrInstances}
    isTodayMonth={currentMonth === today.slice(0, 7)}
    canPrev={prevMonth >= MONTH_MIN}
    canNext={nextMonth <= MONTH_MAX}
    {updatedAtLabel}
    refreshing={refreshBusy}
    onRefresh={refresh}
    {tag}
    tags={tagOptions}
    onTagChange={(value) => (tag = value)}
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
      <span>{errorMessage ?? 'Failed to load calendar'}</span>
      <button type="button" onclick={retry} class="btn btn-sm btn-ghost">Retry</button>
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
    {#if query.data && entries.length > 0 && visibleEntries.length === 0 && hasActiveFilters(filters)}
      <div class="flex flex-col items-center justify-center py-16 text-center gap-3" role="status">
        <p class="text-sm opacity-60">No entries match your filters</p>
        <button type="button" class="btn btn-sm" onclick={clearFilters}>Clear filters</button>
      </div>
    {:else if effectiveSettings.view === 'month'}
      <CalendarGrid
        {cells}
        {today}
        {currentMonth}
        services={serviceList}
        {weekStart}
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
        <div class="flex items-center gap-6 flex-wrap">
          {#each STATUS_ORDER as status}
            <span class="flex items-center gap-1.5">
              <StatusIcon {status} extraClass="size-4" hideLabel />
              {STATUS_DISPLAY[status].label}
            </span>
          {/each}
        </div>
      </div>
    </div>
  {/if}
</div>

<script lang="ts">
  import {
    createQuery,
    useQueryClient,
    type QueryFunctionContext,
  } from '@tanstack/svelte-query';
  import { MediaQuery } from 'svelte/reactivity';
  import { ApiError, createCalendarRequester } from '../lib/calendarRequest.js';
  import {
    fetchCalendar,
    type CalendarEntry,
    type CalendarResponse,
    type ServiceStatus,
  } from '../lib/api.js';
  import { resolveWeekStart } from '../lib/calendar.js';
  import {
    STATUS_DISPLAY,
    STATUS_ORDER,
    formatFetchedAt,
    formatMonth,
  } from '../lib/display.js';
  import {
    ALL_FILTER,
    collectTags,
    filterEntries,
    hasActiveFilters,
    type EntryFilters,
  } from '../lib/filters.js';
  import { buildCalendarGrid, type CalendarCell } from '../lib/grid.js';
  import {
    SETTINGS_KEY,
    VIEW_VALUES,
    normalizeSavedSettings,
    type Settings,
  } from '../lib/settings.js';
  import { sourceColor } from '../lib/sourceColor.js';
  import {
    MONTH_MAX,
    MONTH_MIN,
    readMonthFromUrl,
    writeMonthToUrl,
  } from '../lib/urlState.js';
  import { useLocalStorage } from '../lib/useLocalStorage.svelte.js';
  import { useToday } from '../lib/useToday.svelte.js';
  import AgendaView from './AgendaView.svelte';
  import CalendarGrid from './CalendarGrid.svelte';
  import CalendarTopBar from './CalendarTopBar.svelte';
  import StatusIcon from './StatusIcon.svelte';

  const STALE_TIME = 60_000;
  const ACTIVE_REFETCH_INTERVAL = 2_000;
  const QUEUE_REFETCH_INTERVAL = 30_000;
  const IDLE_REFETCH_INTERVAL = 5 * 60 * 1000;

  const todayState = useToday();
  let today = $derived(todayState.value);

  const now = new Date();
  const initialTodayMonth = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
  const initialMonth = readMonthFromUrl(
    typeof window === 'undefined' ? '' : window.location.search,
  );
  // null follows today, so an open tab moves to the new month by itself.
  let selectedMonth = $state<string | null>(
    initialMonth === initialTodayMonth ? null : initialMonth,
  );
  let currentMonth = $derived(selectedMonth ?? today.slice(0, 7));

  function shiftMonth(base: string, delta: number): string {
    const [year, month] = base.split('-').map(Number);
    const d = new Date(year, month - 1 + delta, 1);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
  }

  let prevMonth = $derived(shiftMonth(currentMonth, -1));
  let nextMonth = $derived(shiftMonth(currentMonth, +1));

  const smallScreen = new MediaQuery('max-width: 767px');

  let storedSettings = useLocalStorage<Partial<Settings>>(
    SETTINGS_KEY,
    {},
    normalizeSavedSettings,
  );

  let effectiveSettings = $derived<Settings>({
    view: storedSettings.value.view ?? (smallScreen.current ? 'agenda' : 'month'),
    service: storedSettings.value.service ?? 'all',
    status: storedSettings.value.status ?? 'all',
    weekStart: storedSettings.value.weekStart ?? 'auto',
    theme: storedSettings.value.theme ?? 'dark',
  });

  const prefersDark = new MediaQuery('prefers-color-scheme: dark');

  $effect(() => {
    const { theme } = effectiveSettings;
    const dark = theme === 'dark' || (theme === 'system' && prefersDark.current);
    document.documentElement.dataset.theme = dark ? 'dracula' : 'light';
  });

  let weekStart = $derived(resolveWeekStart(effectiveSettings.weekStart));

  let tag = $state(ALL_FILTER);

  // Remember services from the last rendered query result so errors stay visible while another month loads.
  let lastServices = $state.raw<ServiceStatus[] | null>(null);

  let pendingRefresh: string | null = null;
  let pendingManualMonth: string | null = null;
  let manualRefreshing = $state(false);
  let cooldownEpoch = $state(0);
  const requester = createCalendarRequester(fetchCalendar, () => {
    cooldownEpoch += 1;
  });

  const queryClient = useQueryClient();

  const query = createQuery(() => ({
    // Rebuild options when a 429 cooldown ends so polling re-arms.
    meta: { cooldownEpoch },
    queryKey: ['calendar', currentMonth] as const,
    queryFn: ({ queryKey, signal }: QueryFunctionContext<readonly ['calendar', string]>) => {
      const month = queryKey[1];
      const manual = pendingManualMonth === month;
      if (manual) pendingManualMonth = null;
      const refresh = pendingRefresh === month;
      if (refresh) pendingRefresh = null;
      if (!manual && !requester.canAutoRefetch()) {
        const cached = queryClient.getQueryData<CalendarResponse>(['calendar', month]);
        if (cached) return cached;
      }
      return requester.request(month, signal, { manual, refresh });
    },
    staleTime: STALE_TIME,
    refetchInterval: (query) => {
      if (!requester.canAutoRefetch()) return false;
      const state = query.state;
      if (state.status !== 'success' || !state.data || state.data.month !== currentMonth) {
        return IDLE_REFETCH_INTERVAL;
      }
      const refreshing = state.data.services.some((inst) => inst.refreshing);
      if (refreshing) return ACTIVE_REFETCH_INTERVAL;
      const inQueue = state.data.entries.some((e) => e.status === 'queued' || e.status === 'downloading');
      return inQueue ? QUEUE_REFETCH_INTERVAL : IDLE_REFETCH_INTERVAL;
    },
    refetchOnWindowFocus: () => requester.canAutoRefetch(),
    refetchOnReconnect: () => requester.canAutoRefetch(),
  }));

  $effect(() => {
    const data = query.data;
    if (data) lastServices = data.services;
  });

  $effect(() => () => requester.dispose());

  let refreshBusy = $derived(manualRefreshing || query.isLoading);
  let services = $derived(query.data?.services ?? lastServices);
  let serviceList = $derived<ServiceStatus[]>(services ?? []);
  let radarrInstances = $derived(serviceList.filter((instance) => instance.type === 'radarr'));
  let sonarrInstances = $derived(serviceList.filter((instance) => instance.type === 'sonarr'));

  let oldestFetchedAt = $derived.by(() => {
    const data = query.data;
    if (!data || data.month !== currentMonth) return null;
    let oldest: string | null = null;
    let oldestTime = Infinity;
    for (const inst of data.services) {
      if (!inst.fetchedAt) continue;
      const time = Date.parse(inst.fetchedAt);
      if (Number.isNaN(time) || time >= oldestTime) continue;
      oldestTime = time;
      oldest = inst.fetchedAt;
    }
    return oldest;
  });

  let updatedAtLabel = $derived(oldestFetchedAt ? formatFetchedAt(oldestFetchedAt, today) : null);

  let errorMessage = $derived.by(() => {
    const error = query.error;
    if (!error) return null;
    if (error instanceof ApiError && error.status === 429) {
      return 'Too many requests. Try again in a moment.';
    }
    return error instanceof Error ? error.message : 'Failed to load calendar';
  });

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

  let noServices = $derived(services !== null && services.length === 0);

  $effect(() => {
    const service = effectiveSettings.service;
    if (service === 'all' || services === null) return;
    if (services.some((instance) => instance.id === service)) return;

    if (storedSettings.value.service === service) {
      const next = { ...storedSettings.value };
      delete next.service;
      storedSettings.value = next;
    }
  });

  $effect(() => {
    if (selectedMonth === null && readMonthFromUrl(window.location.search) !== null) {
      writeMonthToUrl(null, 'replace');
    }
  });

  let monthName = $derived(formatMonth(currentMonth));

  let entries = $derived(query.data?.entries ?? []);
  let tagOptions = $derived(collectTags(entries));
  let filters = $derived<EntryFilters>({
    service: effectiveSettings.service,
    status: effectiveSettings.status,
    tag,
  });
  let visibleEntries = $derived<CalendarEntry[]>(filterEntries(entries, filters));
  let cells = $derived<CalendarCell[]>(
    buildCalendarGrid(currentMonth, visibleEntries, weekStart),
  );

  function clearFilters() {
    tag = ALL_FILTER;
    if (effectiveSettings.service !== ALL_FILTER || effectiveSettings.status !== ALL_FILTER) {
      handleSettingsChange({ service: ALL_FILTER, status: ALL_FILTER });
    }
  }

  function syncUrlState() {
    const month = readMonthFromUrl(window.location.search);
    if (month !== null && month === today.slice(0, 7)) {
      selectedMonth = null;
      writeMonthToUrl(null, 'replace');
      return;
    }
    selectedMonth = month;
  }

  function handleGlobalKeydown(event: KeyboardEvent) {
    if (event.key !== 'v' && event.key !== 'V') return;
    if (
      event.ctrlKey ||
      event.metaKey ||
      event.altKey ||
      event.repeat ||
      event.defaultPrevented ||
      event.isComposing
    ) {
      return;
    }

    const target = event.target;
    if (target instanceof HTMLElement && target.isContentEditable) return;
    if (
      target instanceof HTMLInputElement &&
      !['button', 'checkbox', 'radio', 'reset', 'submit', 'file', 'image', 'range', 'color'].includes(
        target.type,
      )
    ) {
      return;
    }
    if (target instanceof HTMLTextAreaElement || target instanceof HTMLSelectElement) return;

    const index = VIEW_VALUES.indexOf(effectiveSettings.view);
    const nextView = VIEW_VALUES[(index + 1) % VIEW_VALUES.length];
    handleSettingsChange({ view: nextView });
    event.preventDefault();
  }

  function handleMonthChange(month: string) {
    if (month < MONTH_MIN || month > MONTH_MAX) return;
    const followingToday = month === today.slice(0, 7);
    selectedMonth = followingToday ? null : month;
    writeMonthToUrl(followingToday ? null : month, 'push');
  }

  function handleSettingsChange(patch: Partial<Settings>) {
    if (Object.keys(patch).length === 0) return;
    storedSettings.value = { ...storedSettings.value, ...patch };
  }

  async function refresh() {
    if (refreshBusy) return;
    manualRefreshing = true;
    const month = currentMonth;
    pendingRefresh = month;
    pendingManualMonth = month;
    try {
      await query.refetch({ cancelRefetch: true });
    } finally {
      pendingRefresh = null;
      if (pendingManualMonth === month) pendingManualMonth = null;
      manualRefreshing = false;
    }
  }

  function retry() {
    const month = currentMonth;
    pendingManualMonth = month;
    void query.refetch().finally(() => {
      if (pendingManualMonth === month) pendingManualMonth = null;
    });
  }

  // Preload adjacent months once the current month has data. TanStack skips
  // queries whose cached data is still fresh, so navigation does not refetch.
  $effect(() => {
    const data = query.data;
    if (!data || data.month !== currentMonth) return;
    if (!requester.canAutoRefetch()) return;
    const month = currentMonth;
    for (const target of [shiftMonth(month, -1), shiftMonth(month, +1)]) {
      if (target < MONTH_MIN || target > MONTH_MAX) continue;
      void queryClient.prefetchQuery({
        queryKey: ['calendar', target] as const,
        queryFn: ({ signal }) => requester.request(target, signal, { manual: false, refresh: false }),
        staleTime: STALE_TIME,
        retry: false,
      });
    }
  });
</script>
