<a
  href={entryUrl}
  target="_blank"
  rel="noopener noreferrer"
  class="flex flex-col px-1.5 py-1 border-l-[3px] no-underline {bgClass} {borderClass} hover:brightness-125 transition-all duration-150"
>
  <span class="text-sm truncate leading-tight" title={displayTitleTooltip}>
    {displayTitle}
  </span>
  <span class="text-xs opacity-70 truncate leading-tight">{detailLine}</span>
</a>

<script lang="ts">
  import type { CalendarEntry, InstanceStatus, MediaStatus } from '../lib/api.js';
  import { sourceColor, sourceIndex } from '../lib/sourceColor.js';

  let {
    entry,
    radarrInstances = [],
    sonarrInstances = [],
  }: {
    entry: CalendarEntry;
    radarrInstances?: InstanceStatus[];
    sonarrInstances?: InstanceStatus[];
  } = $props();

  const borderClass = $derived(computeBorderClass(entry.status));

  const bgClass = $derived.by(() => {
    const instances = entry.serviceSource === 'sonarr' ? sonarrInstances : radarrInstances;
    return sourceColor(entry.serviceSource, sourceIndex(instances, entry.instanceId), 'badge');
  });

  const displayTitle = $derived(
    entry.type === 'episode' && entry.metadata?.seriesTitle
      ? entry.metadata.seriesTitle as string
      : entry.title,
  );

  /** Tooltip combines title with instance label for context */
  const displayTitleTooltip = $derived(
    entry.instanceLabel
      ? `${displayTitle} [${entry.instanceLabel}]`
      : displayTitle,
  );

  const episodeTag = $derived(
    entry.type === 'episode' &&
    entry.metadata?.seasonNumber != null &&
    entry.metadata?.episodeNumber != null
      ? `${entry.metadata.seasonNumber}x${entry.metadata.episodeNumber}`
      : null,
  );

  const displayTime = $derived(formatTime(entry));

  const releaseLabel = $derived(
    entry.type === 'movie' && entry.metadata?.releaseType && typeof entry.metadata.releaseType === 'string'
      ? entry.metadata.releaseType as string
      : null,
  );

  /** Unobtrusive instance label indicator (e.g. [HD], [4K]) */
  const instanceLabelTag = $derived(
    entry.instanceLabel ? `[${entry.instanceLabel}]` : null,
  );

  const detailLine = $derived(
    [episodeTag, releaseLabel, instanceLabelTag, displayTime].filter(Boolean).join(' · '),
  );

  const entryUrl = $derived(entry.url ?? '#');

  function formatTime(entry: CalendarEntry): string | null {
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

  function computeBorderClass(status: MediaStatus): string {
    if (status === 'downloaded') return 'border-l-success';
    if (status === 'missing') return 'border-l-error';
    if (status === 'upcoming') return 'border-l-info';
    if (status === 'error') return 'border-l-error';
    return 'border-l-base-300';
  }
</script>
