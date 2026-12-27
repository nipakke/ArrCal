type Source = 'sonarr' | 'radarr';
type Variant = 'legend' | 'badge' | 'agenda';

const COLORS: Record<Source, Record<Variant, readonly string[]>> = {
  sonarr: {
    legend: [
      'border-l-blue-800',
      'border-l-blue-700',
      'border-l-blue-600',
      'border-l-blue-500',
    ],
    badge: ['bg-blue-800', 'bg-blue-700', 'bg-blue-600', 'bg-blue-500'],
    agenda: ['bg-blue-800/70', 'bg-blue-700/70', 'bg-blue-600/70', 'bg-blue-500/70'],
  },
  radarr: {
    legend: [
      'border-l-amber-800',
      'border-l-amber-700',
      'border-l-amber-600',
      'border-l-amber-500',
    ],
    badge: ['bg-amber-800', 'bg-amber-700', 'bg-amber-600', 'bg-amber-500'],
    agenda: ['bg-amber-800/70', 'bg-amber-700/70', 'bg-amber-600/70', 'bg-amber-500/70'],
  },
};

export function sourceColor(source: Source, index: number, variant: Variant): string {
  const colors = COLORS[source][variant];
  const position = Number.isFinite(index) ? Math.trunc(index) : 0;
  return colors[((position % colors.length) + colors.length) % colors.length];
}

export function sourceIndex(
  instances: readonly { id: string }[],
  instanceId: string | undefined,
): number {
  if (!instanceId) return 0;
  const index = instances.findIndex((instance) => instance.id === instanceId);
  return index === -1 ? 0 : index;
}
