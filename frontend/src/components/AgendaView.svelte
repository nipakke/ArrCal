<script lang="ts">
  import type { CalendarCell, CalendarEntry, InstanceStatus, MediaStatus } from '../lib/api.js';
  import { addLocalDays, localDateToday } from '../lib/calendar.js';
  import { sourceColor, sourceIndex } from '../lib/sourceColor.js';

  let {
    cells = [] as CalendarCell[],
    today = localDateToday(),
    radarrInstances = [] as InstanceStatus[],
    sonarrInstances = [] as InstanceStatus[],
  }: {
    cells?: CalendarCell[];
    today?: string;
    radarrInstances?: InstanceStatus[];
    sonarrInstances?: InstanceStatus[];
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
      const airDate = entry.metadata?.airDateUtc;
      if (airDate && typeof airDate === 'string') {
        const d = new Date(airDate);
        if (isNaN(d.getTime())) return null;
        return d.toLocaleTimeString('en-US', {
          hour: 'numeric',
          minute: '2-digit',
          hour12: true,
        });
      }
    }
    return null;
  }

  function episodeTag(entry: CalendarEntry): string | null {
    if (
      entry.type === 'episode' &&
      entry.metadata?.seasonNumber != null &&
      entry.metadata?.episodeNumber != null
    ) {
      return `${entry.metadata.seasonNumber}x${entry.metadata.episodeNumber}`;
    }
    return null;
  }

  function seriesTitle(entry: CalendarEntry): string | null {
    if (entry.type === 'episode' && entry.metadata?.seriesTitle && typeof entry.metadata.seriesTitle === 'string') {
      return entry.metadata.seriesTitle;
    }
    return entry.title;
  }

  function releaseType(entry: CalendarEntry): string | null {
    if (entry.type === 'movie' && entry.metadata?.releaseType && typeof entry.metadata.releaseType === 'string') {
      return entry.metadata.releaseType;
    }
    return null;
  }

  function borderClass(status: MediaStatus): string {
    if (status === 'downloaded') return 'border-l-success';
    if (status === 'missing') return 'border-l-error';
    if (status === 'upcoming') return 'border-l-info';
    if (status === 'error') return 'border-l-error';
    return 'border-l-base-300';
  }

  function bgClass(entry: CalendarEntry): string {
    const instances = entry.serviceSource === 'sonarr' ? sonarrInstances : radarrInstances;
    return sourceColor(entry.serviceSource, sourceIndex(instances, entry.instanceId), 'agenda');
  }

  function entryKey(entry: CalendarEntry): string {
    return `${entry.instanceId ?? ''}|${entry.title}|${entry.type}|${entry.metadata?.seasonNumber ?? ''}|${entry.metadata?.episodeNumber ?? ''}|${entry.metadata?.releaseType ?? ''}`;
  }
</script>

<div class="divide-y divide-base-300">
  {#each activeDays as day}
    {@const isToday = day.date === today}
    <section class="py-4 first:pt-0 last:pb-0 {isToday ? 'bg-primary/[0.07] -mx-4 md:-mx-8 px-4 md:px-8 rounded-none' : ''}">
      <!-- Date header -->
      <h3 class="text-sm font-semibold uppercase tracking-wider mb-3 px-1 {isToday ? 'text-primary' : 'opacity-60'}">
        {formatDateHeader(day.date)}
      </h3>

      <!-- Entries for this day -->
      <div class="space-y-1.5">
        {#each day.entries as entry (entryKey(entry))}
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
              {#if entry.type === 'episode' && entry.title}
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
              {#if entry.instanceLabel}
                <span class="text-sm opacity-50">
                  {entry.instanceLabel}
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
