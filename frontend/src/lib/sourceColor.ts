import type { ServiceStatus, ServiceType } from './api.js';

type Variant = 'legend' | 'badge' | 'agenda';

const COLORS: Record<ServiceType, Record<Variant, readonly string[]>> = {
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

export function sourceColor(source: ServiceType, index: number, variant: Variant): string {
  const colors = COLORS[source][variant];
  return colors[index % colors.length];
}

export function findService(
  services: readonly ServiceStatus[],
  instanceId: string,
): ServiceStatus | undefined {
  return services.find((service) => service.id === instanceId);
}

export function serviceColor(
  services: readonly ServiceStatus[],
  instanceId: string,
  variant: Variant,
): string {
  const service = findService(services, instanceId);
  if (!service) return '';
  const siblings = services.filter((candidate) => candidate.type === service.type);
  const index = siblings.findIndex((candidate) => candidate.id === instanceId);
  return sourceColor(service.type, index, variant);
}
