<script lang="ts">
  import { RELEASE_TYPE_LABELS, type CalendarEntry, type MediaStatus, type ServiceStatus } from '../lib/api.js';
  import { addLocalDays } from '../lib/calendar.js';
  import type { CalendarCell } from '../lib/grid.js';
  import { findService, serviceColor } from '../lib/sourceColor.js';

  let {
    cells = [] as CalendarCell[],
    today,
    services = [] as ServiceStatus[],
  }: {
    cells?: CalendarCell[];
    today: string;
    services?: ServiceStatus[];
  } = $props();

  /** Days that have at least one entry, sorted chronologically. */
  const activeDays = $derived(
    cells
      .filter((c) => c.entries.length > 0)
      .sort((a, b) => a.date.localeCompare(b.date)),
  );

  // -------- helpers ---------------------------------------------------

  function formatDateHeader(dateStr: string): string {
    if (dateStr === today) return 'Today';
    if (dateStr === addLocalDays(today, 1)) return 'Tomorrow';
    const d = new Date(dateStr + 'T12:00:00');
    return d.toLocaleDateString('en-US', { weekday: 'long', month: 'short', day: 'numeric' });
  }

  function formatAirTime(entry: CalendarEntry): string | null {
    if (entry.type === 'episode') {
      const d = new Date(entry.airDateUtc);
      if (Number.isNaN(d.getTime())) return null;
      return d.toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
      });
    }
    return null;
  }

  function episodeTag(entry: CalendarEntry): string | null {
    if (entry.type === 'episode' && entry.season != null && entry.episode != null) {
      return `${entry.season}x${entry.episode}`;
    }
    return null;
  }

  function seriesTitle(entry: CalendarEntry): string {
    if (entry.type === 'episode') return entry.seriesTitle || entry.title;
    return entry.title;
  }

  function releaseType(entry: CalendarEntry): string | null {
    if (entry.type === 'movie') return RELEASE_TYPE_LABELS[entry.releaseType];
    return null;
  }

  function instanceLabel(entry: CalendarEntry): string | null {
    return findService(services, entry.instanceId)?.label ?? null;
  }

  function borderClass(status: MediaStatus): string {
    if (status === 'downloaded') return 'border-l-success';
    if (status === 'missing') return 'border-l-error';
    if (status === 'upcoming') return 'border-l-info';
    if (status === 'error') return 'border-l-error';
    return 'border-l-base-300';
  }

  function bgClass(entry: CalendarEntry): string {
    return serviceColor(services, entry.instanceId, 'agenda');
  }
</script>

<div class="divide-y divide-base-300">
  {#each activeDays as day (day.date)}
    {@const isToday = day.date === today}
    <section class="py-4 first:pt-0 last:pb-0 {isToday ? 'bg-primary/[0.07] -mx-4 md:-mx-8 px-4 md:px-8 rounded-none' : ''}">
      <!-- Date header -->
      <h3 class="text-sm font-semibold uppercase tracking-wider mb-3 px-1 {isToday ? 'text-primary' : 'opacity-60'}">
        {formatDateHeader(day.date)}
      </h3>

      <!-- Entries for this day -->
      <div class="space-y-1.5">
        {#each day.entries as entry (entry.id)}
          <a
            href={entry.url ?? '#'}
            target="_blank"
            rel="noopener noreferrer"
            class="flex items-start gap-3 px-3 py-2.5 border-l-[3px] no-underline rounded-r-lg transition-all duration-150 hover:brightness-125 {borderClass(entry.status)} {bgClass(entry)}"
          >
            <!-- Title column -->
            <div class="flex-1 min-w-0">
              <span class="text-base font-medium truncate block">
                {seriesTitle(entry)}
              </span>
              {#if entry.type === 'episode'}
                <span class="text-sm opacity-70 truncate block">
                  {entry.title}
                </span>
              {/if}
            </div>

            <!-- Detail column (right-aligned) -->
            <div class="flex items-center gap-3 shrink-0">
              {#if episodeTag(entry)}
                <span class="text-sm opacity-70">
                  {episodeTag(entry)}
                </span>
              {/if}
              {#if releaseType(entry)}
                <span class="text-sm opacity-70">
                  {releaseType(entry)}
                </span>
              {/if}
              {#if instanceLabel(entry)}
                <span class="text-sm opacity-50">
                  {instanceLabel(entry)}
                </span>
              {/if}
              {#if formatAirTime(entry)}
                <span class="text-sm opacity-70">
                  {formatAirTime(entry)}
                </span>
              {/if}
            </div>
          </a>
        {/each}
      </div>
    </section>
  {/each}

  {#if activeDays.length === 0}
    <div class="py-12 text-center opacity-50 text-sm">
      No entries this month
    </div>
  {/if}
</div>
