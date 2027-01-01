{#snippet entryBody(group: DayGroup, status: MediaStatus)}
  {const firstEntry = $derived(group.entries[0])}
  {const isGroup = $derived(group.entries.length > 1)}
  {const rangeLabel = $derived(episodeRangeLabel(group.entries))}
  {const airTimeLabel = $derived(groupAirTimeLabel(group.entries))}
  <div class="flex-1 min-w-0">
    <div class="flex items-center gap-1.5 min-w-0">
      {#if !showCovers}
        <StatusIcon {status} extraClass="size-4" />
      {/if}
      <span class="text-base font-medium truncate min-w-0">
        {displayTitle(firstEntry)}
      </span>
    </div>
    {#if isGroup && rangeLabel}
      <span class="flex gap-1 text-sm opacity-70">
        <span class="truncate">{rangeLabel}</span>
      </span>
    {:else if subtitle(firstEntry)}
      <span class="flex gap-1 text-sm opacity-70">
        <span class="truncate">{subtitle(firstEntry)}</span>
        {#if episodeTag(firstEntry)}
          <span class="shrink-0">({episodeTag(firstEntry)})</span>
        {/if}
      </span>
    {/if}
  </div>
  <div class="flex items-center gap-3 shrink-0">
    {#if releaseTypeLabel(firstEntry)}
      <span class="text-sm opacity-70">{releaseTypeLabel(firstEntry)}</span>
    {/if}
    {#if instanceLabel(firstEntry)}
      <span class="text-sm opacity-50">{instanceLabel(firstEntry)}</span>
    {/if}
    {#if airTimeLabel}
      <span class="text-sm opacity-70">{airTimeLabel}</span>
    {/if}
  </div>
{/snippet}

{#snippet cardContent(group: DayGroup)}
  {const firstEntry = $derived(group.entries[0])}
  {const status = $derived(groupStatus(group.entries))}
  {#if showCovers}
    <Cover coverUrl={firstEntry.coverUrl} {status} class="w-14" />
  {/if}
  {@render entryBody(group, status)}
{/snippet}

<div class="w-full max-w-3xl mx-auto divide-y divide-base-300">
  {#each items as item, i (item.kind === 'today' ? `today-${item.date}` : item.cell.date)}
    {#if item.kind === 'today'}
      <div class="flex items-center gap-3 py-3 border-b-0 text-primary">
        <span class="h-px flex-1 bg-primary" aria-hidden="true"></span>
        <span class="text-xs font-semibold uppercase tracking-wider whitespace-nowrap">
          Today
          <span class="font-normal normal-case opacity-80">{formatShortDate(item.date)}</span>
        </span>
        <span class="h-px flex-1 bg-primary" aria-hidden="true"></span>
      </div>
    {:else}
      {const cell = $derived(item.cell)}
      {const groups = $derived(groupDayEntries(cell.entries))}
      {const isToday = $derived(cell.date === today)}
      {const beforeMarker = $derived(items[i + 1]?.kind === 'today')}
      <section class="py-4 {isToday ? 'bg-primary/[0.07] -mx-4 md:-mx-8 px-4 md:px-8 rounded-none' : 'first:pt-0 last:pb-0'} {beforeMarker ? 'border-b-0' : ''}">
        <h3 class="text-sm font-semibold uppercase tracking-wider mb-3 px-1 {isToday ? 'text-primary' : 'opacity-60'}">
          {formatDayHeading(cell.date, today)}
        </h3>

        <div class="space-y-1.5">
          {#each groups as group (group.key)}
            {const firstEntry = $derived(group.entries[0])}
            {const url = $derived(group.entries.find((e) => e.url)?.url ?? null)}
            {const tooltip = $derived(groupSummaryTooltip(group.entries) ?? undefined)}
            {#if url}
              <a
                href={url}
                target="_blank"
                rel="noopener noreferrer"
                title={tooltip}
                class="flex items-start gap-3 px-3 py-2 rounded-lg no-underline transition-all duration-150 hover:brightness-125 {bgClass(firstEntry)}"
              >
                {@render cardContent(group)}
              </a>
            {:else}
              <div title={tooltip} class="flex items-start gap-3 px-3 py-2 rounded-lg {bgClass(firstEntry)}">
                {@render cardContent(group)}
              </div>
            {/if}
          {/each}
        </div>
      </section>
    {/if}
  {/each}

  {#if activeDays.length === 0}
    <div class="py-12 text-center opacity-50 text-sm">
      {isTodayMonth ? 'Nothing more this month' : 'No entries this month'}
    </div>
  {/if}
</div>

<script lang="ts">
  import type { CalendarEntry, MediaStatus, ServiceStatus } from '../lib/api.js';
  import {
    displayTitle,
    episodeRangeLabel,
    episodeTag,
    formatDayHeading,
    formatShortDate,
    groupAirTimeLabel,
    groupStatus,
    groupSummaryTooltip,
    releaseTypeLabel,
    subtitle,
  } from '../lib/display.js';
  import type { CalendarCell } from '../lib/grid.js';
  import { groupDayEntries, type DayGroup } from '../lib/grouping.js';
  import { findService, serviceColor } from '../lib/sourceColor.js';
  import Cover from './Cover.svelte';
  import StatusIcon from './StatusIcon.svelte';

  let {
    cells = [] as CalendarCell[],
    today,
    currentMonth,
    services = [] as ServiceStatus[],
    showCovers = true,
  }: {
    cells?: CalendarCell[];
    today: string;
    currentMonth: string;
    services?: ServiceStatus[];
    showCovers?: boolean;
  } = $props();

  // Grids of neighbouring months can also contain today, so compare months instead of looking for its cell.
  const isTodayMonth = $derived(currentMonth === today.slice(0, 7));

  /** Days that have at least one entry, sorted chronologically. Today's month starts at today. */
  const activeDays = $derived(
    cells
      .filter((cell) => cell.entries.length > 0 && (!isTodayMonth || cell.date >= today))
      .sort((a, b) => a.date.localeCompare(b.date)),
  );

  type AgendaItem =
    | { kind: 'day'; cell: CalendarCell }
    | { kind: 'today'; date: string };

  const todayCell = $derived(isTodayMonth ? (cells.find((cell) => cell.date === today) ?? null) : null);
  const showTodayMarker = $derived(todayCell !== null && todayCell.entries.length === 0);

  /** Days plus a "Today" marker when today has no visible entries. */
  const items = $derived.by<AgendaItem[]>(() => {
    const list: AgendaItem[] = activeDays.map((cell) => ({ kind: 'day', cell }));
    if (!showTodayMarker) return list;

    const marker: AgendaItem = { kind: 'today', date: today };
    const index = list.findIndex((item) => item.kind === 'day' && item.cell.date > today);
    if (index === -1) list.push(marker);
    else list.splice(index, 0, marker);
    return list;
  });

  function instanceLabel(entry: CalendarEntry): string | null {
    return findService(services, entry.instanceId)?.label ?? null;
  }

  function bgClass(entry: CalendarEntry): string {
    return serviceColor(services, entry.instanceId, 'agenda');
  }
</script>
