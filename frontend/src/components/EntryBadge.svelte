{#snippet badgeContent()}
  {#if showCovers}
    <Cover coverUrl={firstEntry.coverUrl} status={status} class="w-10" />
  {:else}
    <StatusIcon {status} extraClass="size-3.5 mt-0.5" />
  {/if}
  <span class="min-w-0 flex-1">
    <span class="block text-sm truncate leading-tight" title={isGroup ? (tooltip ?? undefined) : displayTitleTooltip}>
      {title}
    </span>
    {#if detailLine}
      <span class="block text-xs opacity-70 truncate leading-tight">{detailLine}</span>
    {/if}
  </span>
{/snippet}

{#if url}
  <a
    href={url}
    target="_blank"
    rel="noopener noreferrer"
    title={tooltip ?? undefined}
    class="flex items-start gap-1 px-1.5 py-1 rounded-sm no-underline {bgClass} hover:brightness-125 transition-all duration-150"
  >
    {@render badgeContent()}
  </a>
{:else}
  <div title={tooltip ?? undefined} class="flex items-start gap-1 px-1.5 py-1 rounded-sm {bgClass}">
    {@render badgeContent()}
  </div>
{/if}

<script lang="ts">
  import type { ServiceStatus } from '../lib/api.js';
  import {
    displayTitle,
    episodeRangeLabel,
    groupAirTimeLabel,
    groupStatus,
    groupSummaryTooltip,
    releaseTypeLabel,
  } from '../lib/display.js';
  import type { DayGroup } from '../lib/grouping.js';
  import { findService, serviceColor } from '../lib/sourceColor.js';
  import Cover from './Cover.svelte';
  
  import StatusIcon from './StatusIcon.svelte';

  let {
    group,
    services = [],
    showCovers = true,
  }: {
    group: DayGroup;
    services?: ServiceStatus[];
    showCovers?: boolean;
  } = $props();

  const firstEntry = $derived(group.entries[0]);
  const isGroup = $derived(group.entries.length > 1);
  const status = $derived(groupStatus(group.entries));
  const bgClass = $derived(serviceColor(services, firstEntry.instanceId, 'badge'));
  const service = $derived(findService(services, firstEntry.instanceId));
  const title = $derived(displayTitle(firstEntry));
  const url = $derived(group.entries.find((e) => e.url)?.url ?? null);

  /** Tooltip combines title with instance label for context */
  const displayTitleTooltip = $derived(
    service?.label ? `${title} [${service.label}]` : title,
  );
  const tooltip = $derived(
    isGroup ? groupSummaryTooltip(group.entries) : displayTitleTooltip,
  );

  /** Unobtrusive instance label indicator (e.g. [HD], [4K]) */
  const instanceLabelTag = $derived(service?.label ? `[${service.label}]` : null);

  const detailLine = $derived(
    [
      episodeRangeLabel(group.entries),
      releaseTypeLabel(firstEntry),
      instanceLabelTag,
      groupAirTimeLabel(group.entries),
    ]
      .filter(Boolean)
      .join(' · '),
  );
</script>
