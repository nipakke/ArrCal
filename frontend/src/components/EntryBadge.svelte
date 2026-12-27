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
  import { RELEASE_TYPE_LABELS, type CalendarEntry, type MediaStatus, type ServiceStatus } from '../lib/api.js';
  import { findService, serviceColor } from '../lib/sourceColor.js';

  let {
    entry,
    services = [],
  }: {
    entry: CalendarEntry;
    services?: ServiceStatus[];
  } = $props();

  const borderClass = $derived(computeBorderClass(entry.status));

  const bgClass = $derived(serviceColor(services, entry.instanceId, 'badge'));

  const service = $derived(findService(services, entry.instanceId));

  const displayTitle = $derived(
    entry.type === 'episode' ? (entry.seriesTitle || entry.title) : entry.title,
  );

  /** Tooltip combines title with instance label for context */
  const displayTitleTooltip = $derived(
    service?.label ? `${displayTitle} [${service.label}]` : displayTitle,
  );

  const episodeTag = $derived(
    entry.type === 'episode' && entry.season != null && entry.episode != null
      ? `${entry.season}x${entry.episode}`
      : null,
  );

  const displayTime = $derived(formatTime(entry));

  const releaseLabel = $derived(
    entry.type === 'movie' ? RELEASE_TYPE_LABELS[entry.releaseType] : null,
  );

  /** Unobtrusive instance label indicator (e.g. [HD], [4K]) */
  const instanceLabelTag = $derived(service?.label ? `[${service.label}]` : null);

  const detailLine = $derived(
    [episodeTag, releaseLabel, instanceLabelTag, displayTime].filter(Boolean).join(' · '),
  );

  const entryUrl = $derived(entry.url ?? '#');

  function formatTime(entry: CalendarEntry): string | null {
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

  function computeBorderClass(status: MediaStatus): string {
    if (status === 'downloaded') return 'border-l-success';
    if (status === 'missing') return 'border-l-error';
    if (status === 'upcoming') return 'border-l-info';
    if (status === 'error') return 'border-l-error';
    return 'border-l-base-300';
  }
</script>
