<div class="overflow-x-auto">
  <div class="min-w-[800px] {showCovers ? 'max-md:min-w-[1180px]' : ''}">
    <!-- Day headers -->
    <div class="grid grid-cols-7 mb-1">
      {#each dayHeaders as header}
        <div class="text-center text-xs font-semibold uppercase tracking-wide opacity-60 py-2">
          {header}
        </div>
      {/each}
    </div>

    <!-- Calendar grid -->
    <div class="grid grid-cols-7 gap-px bg-base-300/40 rounded-box overflow-hidden border border-base-300">
      {#each cells as cell (cell.date)}
        <CalendarCell {cell} {today} {currentMonth} {services} {showCovers} />
      {/each}
    </div>
  </div>
</div>

<script lang="ts">
  import CalendarCell from './CalendarCell.svelte';
  import type { ServiceStatus } from '../lib/api.js';
  import { weekdayLabels } from '../lib/display.js';
  import type { CalendarCell as CalendarCellType } from '../lib/grid.js';

  let {
    cells = [] as CalendarCellType[],
    today = '',
    currentMonth = '',
    services = [] as ServiceStatus[],
    weekStart = 0,
    showCovers = true,
  }: {
    cells?: CalendarCellType[];
    today?: string;
    currentMonth?: string;
    services?: ServiceStatus[];
    weekStart?: number;
    showCovers?: boolean;
  } = $props();

  const dayHeaders = $derived(weekdayLabels(weekStart));
</script>
