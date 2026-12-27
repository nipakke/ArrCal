{#snippet badgeContent()}
  {#if showCovers}
    <Cover coverUrl={entry.coverUrl} status={entry.status} class="w-10" />
  {:else}
    <StatusIcon status={entry.status} extraClass="size-3.5 mt-0.5" />
  {/if}
  <span class="min-w-0 flex-1">
    <span class="block text-sm truncate leading-tight" title={displayTitleTooltip}>
      {title}
    </span>
    {#if detailLine}
      <span class="block text-xs opacity-70 truncate leading-tight">{detailLine}</span>
    {/if}
  </span>
{/snippet}

{#if entry.url}
  <a
    href={entry.url}
    target="_blank"
    rel="noopener noreferrer"
    class="flex items-start gap-1 px-1.5 py-1 border-l-[3px] no-underline {bgClass} {borderClass} hover:brightness-125 transition-all duration-150"
  >
    {@render badgeContent()}
  </a>
{:else}
  <div class="flex items-start gap-1 px-1.5 py-1 border-l-[3px] {bgClass} {borderClass}">
    {@render badgeContent()}
  </div>
{/if}

<script lang="ts">
  import type { CalendarEntry, ServiceStatus } from '../lib/api.js';
  import {
    STATUS_DISPLAY,
    displayTitle,
    episodeTag,
    formatAirTime,
    releaseTypeLabel,
  } from '../lib/display.js';
  import { findService, serviceColor } from '../lib/sourceColor.js';
  import Cover from './Cover.svelte';
  import StatusIcon from './StatusIcon.svelte';

  let {
    entry,
    services = [],
    showCovers = true,
  }: {
    entry: CalendarEntry;
    services?: ServiceStatus[];
    showCovers?: boolean;
  } = $props();

  const status = $derived(STATUS_DISPLAY[entry.status]);
  const borderClass = $derived(status.borderClass);
  const bgClass = $derived(serviceColor(services, entry.instanceId, 'badge'));
  const service = $derived(findService(services, entry.instanceId));
  const title = $derived(displayTitle(entry));

  /** Tooltip combines title with instance label for context */
  const displayTitleTooltip = $derived(
    service?.label ? `${title} [${service.label}]` : title,
  );

  const releaseLabel = $derived(releaseTypeLabel(entry));

  /** Unobtrusive instance label indicator (e.g. [HD], [4K]) */
  const instanceLabelTag = $derived(service?.label ? `[${service.label}]` : null);

  const detailLine = $derived(
    [episodeTag(entry), releaseLabel, instanceLabelTag, formatAirTime(entry)]
      .filter(Boolean)
      .join(' · '),
  );

</script>
