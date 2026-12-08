import { useId, useMemo, useState } from 'react'
import {
  sankey,
  sankeyJustify,
  sankeyLinkHorizontal,
  type SankeyExtraProperties,
  type SankeyGraph,
  type SankeyLink,
  type SankeyNode,
} from 'd3-sankey'
import { useAuth } from '../auth/AuthContext'
import type { MoneyMap as MoneyMapData, MoneyMapNode } from '../lib/api'
import { formatCents, formatCentsAmount, formatHours } from '../lib/format'

type LayoutNode = MoneyMapNode & SankeyExtraProperties
type LayoutLink = {
  source: string | number | SankeyNode<LayoutNode, LayoutLink>
  target: string | number | SankeyNode<LayoutNode, LayoutLink>
  value_cents: number
  value: number
} & SankeyExtraProperties

type Hover =
  | { kind: 'node'; node: LayoutNode; x: number; y: number }
  | {
      kind: 'link'
      link: SankeyLink<LayoutNode, LayoutLink>
      index: number
      x: number
      y: number
    }

const CURRENCIES = ['MXN', 'USD', 'EUR'] as const

const NODE_COLORS: Record<MoneyMapNode['kind'], string> = {
  client: '#c9a227',
  project: '#4f7cac',
  person: '#7fa8cc',
  people: '#7fa8cc',
  tool: '#6f8f7a',
  tax: '#b07d55',
  extra: '#8fa07a',
  reserve: '#64748b',
}

const KIND_LABELS: Record<MoneyMapNode['kind'], string> = {
  client: 'Origen del dinero',
  project: 'Proyecto',
  person: 'Persona del equipo',
  people: 'Equipo agregado',
  tool: 'Herramientas y gastos',
  tax: 'Impuesto',
  extra: 'Costo extra',
  reserve: 'Presupuesto no ejercido',
}

const percentFormat = new Intl.NumberFormat('es-MX', {
  maximumFractionDigits: 1,
})

function percentOf(amount: number, total: number): string {
  if (total <= 0) return '0%'
  return `${percentFormat.format((amount / total) * 100)}%`
}

function wrapLabel(value: string, maxChars: number): string[] {
  const words = value.split(/\s+/).filter(Boolean)
  const lines: string[] = []
  let current = ''

  for (const word of words) {
    if (current === '') {
      current = word
      continue
    }

    if (`${current} ${word}`.length <= maxChars) {
      current = `${current} ${word}`
    } else {
      lines.push(current)
      current = word
    }
  }

  if (current !== '') lines.push(current)
  return lines.length > 0 ? lines : [value]
}

function nodeLabel(node: LayoutNode, total: number): string {
  return `${formatCents(node.amount_cents, node.currency)} · ${percentOf(node.amount_cents, total)}`
}

function nodeColor(node: LayoutNode): string {
  return NODE_COLORS[node.kind] ?? '#94a3b8'
}

export function MoneyMap({
  data,
  currency,
  onCurrencyChange,
}: {
  data: MoneyMapData
  currency: string
  onCurrencyChange: (currency: string) => void
}) {
  const uid = useId().replace(/:/g, '')
  const { user } = useAuth()
  const [hover, setHover] = useState<Hover | null>(null)
  const canSeeRates =
    data.can_see_rates && (user?.role === 'gestor' || user?.role === 'admin')

  const layout = useMemo(() => {
    const positiveLinks = data.links.filter((link) => link.value_cents > 0)
    const usedIds = new Set(
      positiveLinks.flatMap((link) => [link.source, link.target]),
    )
    const nodes = data.nodes.filter((node) => usedIds.has(node.id))

    if (nodes.length === 0 || positiveLinks.length === 0 || data.totals.total_cents <= 0) {
      return null
    }

    const width = 1180
    const height = Math.max(620, nodes.length * 58, 460)

    const generator = sankey<LayoutNode, LayoutLink>()
      .nodeId((node) => node.id)
      .nodeWidth(14)
      .nodePadding(16)
      .nodeAlign(sankeyJustify)
      .extent([
        [220, 96],
        [width - 280, height - 36],
      ])

    try {
      const graph = generator({
        nodes: nodes.map((node) => ({ ...node })),
        links: positiveLinks.map((link) => ({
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

  const labelLayout = useMemo(() => {
    const positions = new Map<
      string,
      {
        y: number
        centerY: number
        nodeEdge: number
        anchorX: number
        align: 'start' | 'end'
      }
    >()

    if (!layout) return positions

    const groups: Record<'left' | 'right', LayoutNode[]> = { left: [], right: [] }
    for (const node of layout.graph.nodes) {
      if (node.kind === 'project') continue
      groups[node.column === 0 ? 'left' : 'right'].push(node)
    }

    const gap = 32
    const top = 62
    const bottom = layout.height - 46

    for (const side of ['left', 'right'] as const) {
      const items = groups[side]
        .map((node) => {
          const x0 = node.x0 ?? 0
          const x1 = node.x1 ?? 0
          const centerY = ((node.y0 ?? 0) + (node.y1 ?? 0)) / 2
          return { node, centerY, x0, x1 }
        })
        .sort((a, b) => a.centerY - b.centerY)

      if (items.length === 0) continue

      const ys = items.map((item) =>
        Math.max(top, Math.min(bottom, item.centerY)),
      )

      for (let pass = 0; pass < 3; pass += 1) {
        for (let index = 1; index < ys.length; index += 1) {
          ys[index] = Math.max(ys[index], ys[index - 1] + gap)
        }
        for (let index = ys.length - 2; index >= 0; index -= 1) {
          ys[index] = Math.min(ys[index], ys[index + 1] - gap)
        }
        ys[0] = Math.max(ys[0], top)
        ys[ys.length - 1] = Math.min(ys[ys.length - 1], bottom)
      }

      items.forEach((item, index) => {
        positions.set(item.node.id, {
          y: ys[index],
          centerY: item.centerY,
          nodeEdge: side === 'left' ? item.x0 : item.x1,
          anchorX: side === 'left' ? item.x0 - 12 : item.x1 + 12,
          align: side === 'left' ? 'end' : 'start',
        })
      })
    }

    return positions
  }, [layout])

  const focus = useMemo(() => {
    if (!layout || !hover) return null

    const linkIndexes = new Set<number>()
    const nodeIds = new Set<string>()

    if (hover.kind === 'node') {
      nodeIds.add(hover.node.id)
      layout.graph.links.forEach((link, index) => {
        const source = link.source as LayoutNode
        const target = link.target as LayoutNode
        if (source.id === hover.node.id || target.id === hover.node.id) {
          linkIndexes.add(index)
          nodeIds.add(source.id)
          nodeIds.add(target.id)
        }
      })
    } else {
      linkIndexes.add(hover.index)
      const source = hover.link.source as LayoutNode
      const target = hover.link.target as LayoutNode
      nodeIds.add(source.id)
      nodeIds.add(target.id)
    }

    return { linkIndexes, nodeIds }
  }, [hover, layout])

  return (
    <div className="money-map">
      <div className="map-topline">
        <div className="map-project">
          <span className="map-project-label">Proyecto</span>
          <strong className="map-project-name">{data.project.name}</strong>
        </div>
        <div className="segmented" role="group" aria-label="Divisa del Mapa del Dinero">
          {CURRENCIES.map((code) => (
            <button
              key={code}
              type="button"
              className={currency === code ? 'is-active' : ''}
              aria-pressed={currency === code}
              onClick={() => onCurrencyChange(code)}
            >
              {code}
            </button>
          ))}
        </div>
      </div>

      <div className="map-summary">
        <article className="map-summary-card is-total">
          <span>Total</span>
          <strong>
            <span className="map-summary-currency">{data.totals.currency}</span>
            {formatCentsAmount(data.totals.total_cents)}
          </strong>
          <small>{formatHours(data.totals.hours)} registradas</small>
        </article>
        <article className="map-summary-card">
          <span>Personas</span>
          <strong>
            <span className="map-summary-currency">{data.totals.currency}</span>
            {formatCentsAmount(data.totals.people_cents)}
          </strong>
          <small>Equipo y horas</small>
        </article>
        <article className="map-summary-card">
          <span>Impuestos</span>
          <strong>
            <span className="map-summary-currency">{data.totals.currency}</span>
            {formatCentsAmount(data.totals.taxes_cents)}
          </strong>
          <small>IVA del presupuesto</small>
        </article>
        <article className="map-summary-card">
          <span>Extras</span>
          <strong>
            <span className="map-summary-currency">{data.totals.currency}</span>
            {formatCentsAmount(data.totals.extras_cents)}
          </strong>
          <small>Riesgo, margen e imprevistos</small>
        </article>
      </div>

      {!layout ? (
        <div className="empty-map">
          <p>Este proyecto todavía no tiene montos para dibujar el Mapa del Dinero.</p>
          <span>Registra un presupuesto o gastos para ver el flujo.</span>
        </div>
      ) : (
        <>
          <div className="money-map-canvas">
            <svg
              className="money-map-svg"
              viewBox={`0 0 ${layout.width} ${layout.height}`}
              role="img"
              aria-label={`Mapa del Dinero de ${data.project.name}: cliente, proyecto y destinos`}
              onMouseLeave={() => setHover(null)}
            >
              <defs>
                {layout.graph.links.map((link, index) => {
                  const source = link.source as LayoutNode
                  const target = link.target as LayoutNode
                  const y = ((source.y0 ?? 0) + (source.y1 ?? 0) + (target.y0 ?? 0) + (target.y1 ?? 0)) / 4

                  return (
                    <linearGradient
                      key={`gradient-${index}`}
                      id={`${uid}-link-${index}`}
                      gradientUnits="userSpaceOnUse"
                      x1={source.x1 ?? 0}
                      y1={y}
                      x2={target.x0 ?? 0}
                      y2={y}
                    >
                      <stop offset="0%" stopColor={nodeColor(source)} stopOpacity="0.9" />
                      <stop offset="100%" stopColor={nodeColor(target)} stopOpacity="0.9" />
                    </linearGradient>
                  )
                })}
              </defs>

              {layout.graph.links.map((link, index) => {
                const isDimmed = focus !== null && !focus.linkIndexes.has(index)
                const opacity = focus === null ? 0.48 : isDimmed ? 0.06 : 0.95

                return (
                  <path
                    key={`link-${index}`}
                    d={linkPath(link) ?? undefined}
                    fill="none"
                    stroke={`url(#${uid}-link-${index})`}
                    strokeWidth={Math.max(1.5, link.width ?? 1)}
                    strokeLinecap="butt"
                    strokeOpacity={opacity}
                    pointerEvents="stroke"
                    className="money-map-link"
                    onMouseMove={(event) => {
                      setHover({
                        kind: 'link',
                        link,
                        index,
                        x: event.clientX,
                        y: event.clientY,
                      })
                    }}
                    onMouseLeave={() => setHover(null)}
                  />
                )
              })}

              {layout.graph.nodes.map((node) => {
                const x0 = node.x0 ?? 0
                const x1 = node.x1 ?? 0
                const y0 = node.y0 ?? 0
                const y1 = node.y1 ?? 0
                const height = Math.max(3, y1 - y0)
                const width = Math.max(3, x1 - x0)
                const color = nodeColor(node)
                const isDimmed = focus !== null && !focus.nodeIds.has(node.id)
                const centerX = (x0 + x1) / 2
                const centerY = (y0 + y1) / 2
                const label = labelLayout.get(node.id)

                return (
                  <g
                    key={node.id}
                    className="money-map-node"
                    opacity={isDimmed ? 0.28 : 1}
                    onMouseMove={(event) => {
                      setHover({
                        kind: 'node',
                        node,
                        x: event.clientX,
                        y: event.clientY,
                      })
                    }}
                    onMouseLeave={() => setHover(null)}
                  >
                    <rect
                      x={x0}
                      y={y0}
                      width={width}
                      height={height}
                      rx={Math.min(7, width / 2)}
                      fill={color}
                      stroke="rgba(255, 255, 255, 0.2)"
                      strokeWidth="1"
                      className="money-map-node-rect"
                    />
                    <rect
                      x={x0 + 1}
                      y={y0 + 1}
                      width={Math.max(1, width - 2)}
                      height={Math.min(4, Math.max(1, height - 2))}
                      rx={2}
                      fill="rgba(255, 255, 255, 0.28)"
                      pointerEvents="none"
                    />

                    {node.kind === 'project' ? (
                      <ProjectLabel
                        node={node}
                        x={centerX}
                        y0={y0}
                        total={data.totals.total_cents}
                      />
                    ) : (
                      <SideLabel
                        node={node}
                        y={label?.y ?? centerY}
                        centerY={centerY}
                        nodeEdge={label?.nodeEdge ?? (node.column === 0 ? x0 : x1)}
                        align={label?.align ?? (node.column === 0 ? 'end' : 'start')}
                        anchorX={label?.anchorX ?? (node.column === 0 ? x0 - 12 : x1 + 12)}
                        total={data.totals.total_cents}
                      />
                    )}
                  </g>
                )
              })}
            </svg>
          </div>

          <div className="map-legend">
            <span><i className="dot dot-client" />Cliente</span>
            <span><i className="dot dot-project" />Proyecto</span>
            <span><i className="dot dot-person" />Personas</span>
            <span><i className="dot dot-tool" />Herramientas y gastos</span>
            <span><i className="dot dot-tax" />Impuestos</span>
            <span><i className="dot dot-extra" />Extras</span>
          </div>
          <p className="map-hint">Desliza horizontalmente para ver el mapa completo.</p>
        </>
      )}

      {hover && layout && (
        <MapTooltip
          hover={hover}
          total={data.totals.total_cents}
          canSeeRates={canSeeRates}
        />
      )}
    </div>
  )
}

function ProjectLabel({
  node,
  x,
  y0,
  total,
}: {
  node: LayoutNode
  x: number
  y0: number
  total: number
}) {
  const lines = wrapLabel(node.name, 30)
  const amountY = y0 - 8
  const lastLineY = amountY - 14
  const firstLineY = lastLineY - (lines.length - 1) * 13

  return (
    <>
      <text x={x} y={firstLineY} textAnchor="middle" className="money-map-label">
        {lines.map((line, index) => (
          <tspan key={`${line}-${index}`} x={x} dy={index === 0 ? 0 : 13}>
            {line}
          </tspan>
        ))}
      </text>
      <text x={x} y={amountY} textAnchor="middle" className="money-map-sublabel">
        {nodeLabel(node, total)}
      </text>
    </>
  )
}

function SideLabel({
  node,
  y,
  centerY,
  nodeEdge,
  anchorX,
  align,
  total,
}: {
  node: LayoutNode
  y: number
  centerY: number
  nodeEdge: number
  align: 'start' | 'end'
  anchorX: number
  total: number
}) {
  const elbowX = align === 'start' ? nodeEdge + 7 : nodeEdge - 7
  const endX = align === 'start' ? anchorX - 3 : anchorX + 3
  const needsConnector = Math.abs(y - centerY) > 1.5

  return (
    <>
      {needsConnector && (
        <path
          d={`M ${nodeEdge} ${centerY} H ${elbowX} L ${endX} ${y}`}
          className="money-map-connector"
          pointerEvents="none"
        />
      )}
      <text x={anchorX} y={y - 5} textAnchor={align} className="money-map-label">
        {node.name}
      </text>
      <text x={anchorX} y={y + 9} textAnchor={align} className="money-map-sublabel">
        {nodeLabel(node, total)}
      </text>
    </>
  )
}

function MapTooltip({
  hover,
  total,
  canSeeRates,
}: {
  hover: Hover
  total: number
  canSeeRates: boolean
}) {
  const left = Math.min(hover.x + 18, window.innerWidth - 310)
  const top = Math.min(hover.y + 18, window.innerHeight - 220)

  if (hover.kind === 'node') {
    const node = hover.node

    return (
      <div className="map-tooltip" style={{ left, top }}>
        <strong>{node.name}</strong>
        <span>
          {formatCents(node.amount_cents, node.currency)} · {percentOf(node.amount_cents, total)} del total
        </span>
        {node.hours && <span>{formatHours(node.hours)} registradas</span>}
        {canSeeRates && node.rate_cents !== null && (
          <span>
            Tarifa: {formatCents(node.rate_cents, node.currency)} / hora
          </span>
        )}
        <small>{KIND_LABELS[node.kind]}</small>
      </div>
    )
  }

  const source = hover.link.source as LayoutNode
  const target = hover.link.target as LayoutNode

  return (
    <div className="map-tooltip" style={{ left, top }}>
      <strong>
        {source.name} → {target.name}
      </strong>
      <span>
        {formatCents(hover.link.value_cents, target.currency)} · {percentOf(hover.link.value_cents, total)} del total
      </span>
      {target.hours && <span>{formatHours(target.hours)} en {target.name}</span>}
      {canSeeRates && target.rate_cents !== null && (
        <span>
          Tarifa: {formatCents(target.rate_cents, target.currency)} / hora
        </span>
      )}
      <small>Flujo del Mapa del Dinero</small>
    </div>
  )
}
