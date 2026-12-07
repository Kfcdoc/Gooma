import { useMemo, useState } from 'react'
import {
  sankey,
  sankeyLinkHorizontal,
  type SankeyExtraProperties,
  type SankeyGraph,
  type SankeyLink,
  type SankeyNode,
} from 'd3-sankey'
import type { MoneyMap as MoneyMapData, MoneyMapNode } from '../lib/api'
import { formatCents, formatHours } from '../lib/format'

type LayoutNode = MoneyMapNode & SankeyExtraProperties
type LayoutLink = {
  source: string | number | SankeyNode<LayoutNode, LayoutLink>
  target: string | number | SankeyNode<LayoutNode, LayoutLink>
  value_cents: number
  value: number
} & SankeyExtraProperties

interface HoverState {
  node: MoneyMapNode
  x: number
  y: number
}

const NODE_COLORS: Record<string, string> = {
  client: '#c9a227',
  project: '#e4c96b',
  person: '#d9b44a',
  people: '#d9b44a',
  tool: '#8c7a4a',
  tax: '#c98b6b',
  extra: '#8fa07a',
  reserve: '#6b7280',
}

function truncated(value: string, size = 26): string {
  return value.length > size ? `${value.slice(0, size - 1)}…` : value
}

export function MoneyMap({ data }: { data: MoneyMapData }) {
  const [hover, setHover] = useState<HoverState | null>(null)

  const layout = useMemo(() => {
    if (data.nodes.length === 0 || data.links.length === 0 || data.totals.total_cents <= 0) {
      return null
    }

    const width = 1120
    const height = Math.max(440, data.nodes.length * 48, 360)

    const generator = sankey<LayoutNode, LayoutLink>()
      .nodeId((node) => node.id)
      .nodeWidth(18)
      .nodePadding(15)
      .extent([
        [190, 24],
        [width - 190, height - 24],
      ])

    try {
      const graph = generator({
        nodes: data.nodes.map((node) => ({ ...node })),
        links: data.links.map((link) => ({
          ...link,
          value: link.value_cents / 100,
        })),
      }) as SankeyGraph<LayoutNode, LayoutLink>

      return { graph, width, height }
    } catch {
      return null
    }
  }, [data])

  const linkPath = useMemo(() => sankeyLinkHorizontal<LayoutNode, LayoutLink>(), [])

  if (!layout) {
    return (
      <div className="empty-map">
        <p>Este proyecto todavía no tiene montos para dibujar el Mapa del Dinero.</p>
        <span>Registra un presupuesto o gastos para ver el flujo.</span>
      </div>
    )
  }

  return (
    <div className="money-map">
      <div className="money-map-canvas">
        <svg
          className="money-map-svg"
        viewBox={`0 0 ${layout.width} ${layout.height}`}
        role="img"
        aria-label="Mapa del Dinero: cliente, proyecto y destinos"
      >
        <defs>
          <linearGradient id="gold-flow" x1="0" x2="1">
            <stop offset="0%" stopColor="#c9a227" stopOpacity="0.16" />
            <stop offset="55%" stopColor="#e4c96b" stopOpacity="0.48" />
            <stop offset="100%" stopColor="#a8871b" stopOpacity="0.55" />
          </linearGradient>
          <linearGradient id="node-glow" x1="0" x2="1">
            <stop offset="0%" stopColor="#f6e7b0" />
            <stop offset="100%" stopColor="#c9a227" />
          </linearGradient>
        </defs>

        {layout.graph.links.map((link, index) => (
          <path
            key={`link-${index}`}
            d={linkPath(link as SankeyLink<LayoutNode, LayoutLink>) ?? undefined}
            fill="none"
            stroke="url(#gold-flow)"
            strokeWidth={Math.max(1, link.width ?? 1)}
            strokeLinecap="round"
            className="money-map-link"
          />
        ))}

        {layout.graph.nodes.map((node) => {
          const x0 = node.x0 ?? 0
          const x1 = node.x1 ?? 0
          const y0 = node.y0 ?? 0
          const y1 = node.y1 ?? 0
          const height = Math.max(2, y1 - y0)
          const isDestination = node.column === 2
          const labelX = isDestination ? x1 + 10 : x0 - 10
          const anchor = isDestination ? 'start' : 'end'
          const labelY = y0 + Math.min(height / 2, 14)
          const color = NODE_COLORS[node.kind] ?? '#b8860b'

          return (
            <g
              key={node.id}
              className="money-map-node"
              onMouseMove={(event) => {
                setHover({ node, x: event.clientX, y: event.clientY })
              }}
              onMouseLeave={() => setHover(null)}
            >
              <rect
                x={x0}
                y={y0}
                width={Math.max(2, x1 - x0)}
                height={height}
                rx={4}
                fill={color}
                className="money-map-node-rect"
              />
              <rect
                x={x0}
                y={y0}
                width={Math.max(2, x1 - x0)}
                height={Math.min(3, height)}
                rx={2}
                fill="url(#node-glow)"
              />
              <text
                x={labelX}
                y={labelY}
                textAnchor={anchor}
                className="money-map-label"
              >
                {truncated(node.name, isDestination ? 30 : 22)}
              </text>
              {isDestination && (
                <text
                  x={labelX}
                  y={labelY + 12}
                  textAnchor={anchor}
                  className="money-map-sublabel"
                >
                  {formatCents(node.amount_cents, node.currency)}
                </text>
              )}
            </g>
          )
          })}
        </svg>
      </div>

      {hover && (
        <div
          className="map-tooltip"
          style={{
            left: Math.min(hover.x + 16, window.innerWidth - 300),
            top: Math.min(hover.y + 16, window.innerHeight - 210),
          }}
        >
          <strong>{hover.node.name}</strong>
          <span>{formatCents(hover.node.amount_cents, hover.node.currency)}</span>
          {hover.node.hours && <span>{formatHours(hover.node.hours)} registradas</span>}
          {hover.node.rate && (
            <span>
              Tarifa: {formatCents(hover.node.rate_cents, hover.node.currency)} / hora
            </span>
          )}
          <small>
            {hover.node.kind === 'client' && 'Origen del dinero'}
            {hover.node.kind === 'project' && 'Proyecto'}
            {hover.node.kind === 'person' && 'Persona del equipo'}
            {hover.node.kind === 'people' && 'Equipo agregado'}
            {hover.node.kind === 'tool' && 'Herramientas y gastos'}
            {hover.node.kind === 'tax' && 'Impuesto'}
            {hover.node.kind === 'extra' && 'Costo extra'}
            {hover.node.kind === 'reserve' && 'Presupuesto no ejercido'}
          </small>
        </div>
      )}

      <div className="map-legend">
        <span><i className="dot dot-client" />Cliente</span>
        <span><i className="dot dot-project" />Proyecto</span>
        <span><i className="dot dot-person" />Personas</span>
        <span><i className="dot dot-tool" />Herramientas y gastos</span>
        <span><i className="dot dot-tax" />Impuestos</span>
        <span><i className="dot dot-extra" />Extras</span>
      </div>
      <p className="map-hint">Desliza horizontalmente para ver el mapa completo.</p>
    </div>
  )
}
