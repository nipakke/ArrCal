<div
  class="min-h-16 md:min-h-24 bg-base-100 {isToday && isCurrent ? 'bg-primary/10' : ''} relative"
>
  {#if isCurrent}
    <!-- Day number behind entries -->
    <div
      class="absolute inset-0 flex items-center justify-center pointer-events-none select-none text-5xl md:text-7xl font-bold opacity-15 text-shadow-lg {isToday ? 'text-primary' : 'text-base-content'}"
    >
      {cell.day}
    </div>

    <!-- Entries on top - natural flow so cell expands to fit all entries -->
    <div class="relative z-10 opacity-77 hover:opacity-100 transition-all duration-150 p-0.5">
      <div class="space-y-0.5">
        {#each groups as group (group.key)}
          <EntryBadge {group} {services} {showCovers} />
        {/each}
      </div>
    </div>
  {/if}
  {#if isToday && isCurrent}
    <div class="pointer-events-none absolute inset-x-0 top-0 z-20 h-0.5 bg-primary" aria-hidden="true"></div>
  {/if}
</div>

<script lang="ts">
  import EntryBadge from './EntryBadge.svelte';
  import type { ServiceStatus } from '../lib/api.js';
  import type { CalendarCell as CalendarCellType } from '../lib/grid.js';
  import { groupDayEntries } from '../lib/grouping.js';

  let {
    cell,
    today = '',
    currentMonth = '',
    services = [] as ServiceStatus[],
    showCovers = true,
  }: {
    cell: CalendarCellType;
    today?: string;
    currentMonth?: string;
    services?: ServiceStatus[];
    showCovers?: boolean;
  } = $props();

  const isToday = $derived(cell.date === today);
  const isCurrent = $derived(cell.date.slice(0, 7) === currentMonth);
  const groups = $derived(isCurrent ? groupDayEntries(cell.entries) : []);
</script>
