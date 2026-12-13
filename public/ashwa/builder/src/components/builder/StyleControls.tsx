import { useState, type CSSProperties, type ReactNode } from 'react'
import type { Box, BuilderNode, HoverStyle, SizeUnit, StyleBag } from '../../types/schema'
import { useBuilder } from '../../store/builderStore'
import { BG_POSITIONS, FONTS, SIZE_UNITS, isOverridden } from '../../lib/style'
import { ImageField } from './ImageField'

export function StyleControls({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  const device = api.state.device
  const bag = node.styles[device] || {}
  const isLayout = node.type === 'section' || node.type === 'row' || node.type === 'column'
  const [open, setOpen] = useState(isLayout ? 'layout' : 'type')
  const [face, setFace] = useState<'normal' | 'hover'>('normal')
  const set = (key: keyof StyleBag, value: unknown) => api.setStyle(node.id, key, value)
  const toggle = (id: string) => setOpen((current) => (current === id ? '' : id))
  return (
    <>
      {isLayout ? (
        <p style={hint}>
          {node.type === 'section' ? 'Section' : node.type === 'row' ? 'Row' : 'Column'} · Style
        </p>
      ) : null}
      <div style={switcher}>
        {(['normal', 'hover'] as const).map((mode) => (
          <button key={mode} type="button" onClick={() => setFace(mode)} style={pill(face === mode)}>{mode === 'normal' ? 'Normal' : 'Hover'}</button>
        ))}
      </div>
      {face === 'hover' ? <HoverFields bag={bag} set={set} /> : (
        <>
          {isLayout ? (
            <>
              <Fold title="Layout" open={open === 'layout'} onToggle={() => toggle('layout')}>
                <LayoutFields node={node} bag={bag} set={set} />
              </Fold>
              <Fold title="Spacing" open={open === 'space'} onToggle={() => toggle('space')}>
                <Sides label="Margin" value={bag.margin} unit={bag.marginUnit || 'px'} onChange={(box) => set('margin', box)} onUnit={(u) => set('marginUnit', u)} />
                <Sides label="Padding" value={bag.padding} unit={bag.paddingUnit || 'px'} onChange={(box) => set('padding', box)} onUnit={(u) => set('paddingUnit', u)} />
              </Fold>
              <Fold title="Background" open={open === 'background'} onToggle={() => toggle('background')}>
                <BackgroundFields bag={bag} set={set} />
              </Fold>
              <Fold title="Border" open={open === 'border'} onToggle={() => toggle('border')}>
                <BorderFields bag={bag} set={set} />
              </Fold>
              <Fold title="Typography" open={open === 'type'} onToggle={() => toggle('type')}>
                <TypographyFields node={node} bag={bag} set={set} device={device} />
              </Fold>
            </>
          ) : (
            <>
              <Fold title="Typography" open={open === 'type'} onToggle={() => toggle('type')}>
                <TypographyFields node={node} bag={bag} set={set} device={device} />
              </Fold>
              <Fold title="Background" open={open === 'background'} onToggle={() => toggle('background')}>
                <BackgroundFields bag={bag} set={set} />
              </Fold>
              <Fold title="Layout" open={open === 'layout'} onToggle={() => toggle('layout')}>
                <LayoutFields node={node} bag={bag} set={set} />
              </Fold>
              <Fold title="Spacing" open={open === 'space'} onToggle={() => toggle('space')}>
                <Sides label="Margin" value={bag.margin} unit={bag.marginUnit || 'px'} onChange={(box) => set('margin', box)} onUnit={(u) => set('marginUnit', u)} />
                <Sides label="Padding" value={bag.padding} unit={bag.paddingUnit || 'px'} onChange={(box) => set('padding', box)} onUnit={(u) => set('paddingUnit', u)} />
              </Fold>
              <Fold title="Border" open={open === 'border'} onToggle={() => toggle('border')}>
                <BorderFields bag={bag} set={set} />
              </Fold>
            </>
          )}
        </>
      )}
    </>
  )
}

function LayoutFields({ node, bag, set }: { node: BuilderNode; bag: StyleBag; set: (key: keyof StyleBag, value: unknown) => void }) {
  const section = node.type === 'section'
  const heightMode = bag.heightMode || 'default'
  return (
    <>
      {section || node.type === 'column' ? (
        <Row label="Content Width">
          <select value={bag.maxWidth || (section ? 'boxed' : '')} onChange={(e) => set('maxWidth', e.target.value)} style={input}>
            <option value="">Default</option>
            <option value="boxed">Boxed</option>
            <option value="full">Full Width</option>
          </select>
        </Row>
      ) : null}
      {section && (bag.maxWidth || 'boxed') !== 'full' ? (
        <SizeField
          label="Width"
          value={bag.contentWidth}
          unit={bag.contentWidthUnit || 'px'}
          placeholder="1120"
          onValue={(v) => set('contentWidth', v)}
          onUnit={(u) => set('contentWidthUnit', u)}
        />
      ) : null}
      {node.type === 'column' || !section ? (
        <SizeField
          label="Width"
          value={bag.width}
          unit={bag.widthUnit || '%'}
          onValue={(v) => set('width', v)}
          onUnit={(u) => set('widthUnit', u)}
        />
      ) : null}
      {section ? (
        <>
          <Row label="Height">
            <select value={heightMode} onChange={(e) => set('heightMode', e.target.value)} style={input}>
              <option value="default">Default</option>
              <option value="full">Fit To Screen</option>
              <option value="min-height">Min Height</option>
            </select>
          </Row>
          {heightMode === 'min-height' ? (
            <SizeField
              label="Min Height"
              value={bag.minHeight ?? 400}
              unit={bag.minHeightUnit || 'px'}
              onValue={(v) => set('minHeight', v)}
              onUnit={(u) => set('minHeightUnit', u)}
            />
          ) : null}
          {heightMode === 'full' || heightMode === 'min-height' ? (
            <Row label="Column Position">
              <select value={bag.align || ''} onChange={(e) => set('align', e.target.value)} style={input}>
                <option value="">Default</option>
                <option value="stretch">Stretch</option>
                <option value="start">Top</option>
                <option value="center">Middle</option>
                <option value="end">Bottom</option>
              </select>
            </Row>
          ) : null}
        </>
      ) : (
        <SizeField
          label="Min Height"
          value={bag.minHeight}
          unit={bag.minHeightUnit || 'px'}
          onValue={(v) => set('minHeight', v)}
          onUnit={(u) => set('minHeightUnit', u)}
        />
      )}
      <SizeField label="Height" value={bag.height} unit={bag.heightUnit || 'px'} onValue={(v) => set('height', v)} onUnit={(u) => set('heightUnit', u)} />
      <SizeField label="Max Height" value={bag.maxHeight} unit={bag.maxHeightUnit || 'px'} onValue={(v) => set('maxHeight', v)} onUnit={(u) => set('maxHeightUnit', u)} />
      <Row label="Overflow">
        <select value={bag.overflow || 'visible'} onChange={(e) => set('overflow', e.target.value)} style={input}>
          <option value="visible">Visible</option><option value="hidden">Hidden</option>
        </select>
      </Row>
      {section ? (
        <SizeField
          label="Columns Gap"
          value={bag.colGap ?? bag.gap}
          unit={bag.colGapUnit || bag.gapUnit || 'px'}
          onValue={(v) => { set('colGap', v); set('gap', v) }}
          onUnit={(u) => { set('colGapUnit', u); set('gapUnit', u) }}
        />
      ) : null}
      <Row label="Direction">
        <select value={bag.direction || ''} onChange={(e) => set('direction', e.target.value)} style={input}>
          <option value="">Default</option><option value="row">Row</option><option value="column">Column</option><option value="row-reverse">Row reverse</option><option value="column-reverse">Column reverse</option>
        </select>
      </Row>
      <Row label="Vertical Align">
        <select value={bag.justify || ''} onChange={(e) => set('justify', e.target.value)} style={input}>
          <option value="">Default</option><option value="start">Top</option><option value="center">Middle</option><option value="end">Bottom</option><option value="between">Space Between</option><option value="around">Space Around</option>
        </select>
      </Row>
      {!section ? (
        <Row label="Align">
          <select value={bag.align || ''} onChange={(e) => set('align', e.target.value)} style={input}>
            <option value="">Default</option><option value="start">Start</option><option value="center">Center</option><option value="end">End</option><option value="stretch">Stretch</option>
          </select>
        </Row>
      ) : null}
      {!section ? (
        <>
          <SizeField label="Col gap" value={bag.colGap ?? bag.gap} unit={bag.colGapUnit || bag.gapUnit || 'px'} onValue={(v) => set('colGap', v)} onUnit={(u) => set('colGapUnit', u)} />
          <SizeField label="Row gap" value={bag.rowGap ?? bag.gap} unit={bag.rowGapUnit || bag.gapUnit || 'px'} onValue={(v) => set('rowGap', v)} onUnit={(u) => set('rowGapUnit', u)} />
        </>
      ) : null}
      {node.type !== 'section' && node.type !== 'row' && node.type !== 'column' ? (
        <Row label="Columns"><input type="number" value={bag.columns ?? ''} onChange={(e) => set('columns', num(e.target.value))} style={input} /></Row>
      ) : null}
    </>
  )
}

function TypographyFields({ node, bag, set, device }: { node: BuilderNode; bag: StyleBag; set: (key: keyof StyleBag, value: unknown) => void; device: 'desktop' | 'tablet' | 'mobile' }) {
  return (
    <>
      <Row label="Font" on={isOverridden(node, device, 'fontFamily')}>
        <select value={bag.fontFamily || ''} onChange={(e) => set('fontFamily', e.target.value)} style={input}><option value="">Inherit</option>{FONTS.map((font) => <option key={font}>{font}</option>)}</select>
      </Row>
      <SizeField label="Size" value={bag.fontSize} unit={bag.fontSizeUnit || 'px'} onValue={(v) => set('fontSize', v)} onUnit={(u) => set('fontSizeUnit', u)} />
      <Row label="Weight">
        <select value={bag.fontWeight ?? ''} onChange={(e) => set('fontWeight', num(e.target.value))} style={input}>
          <option value="">Inherit</option>
          {[300, 400, 500, 600, 700, 800, 900].map((weight) => <option key={weight} value={weight}>{weight}</option>)}
        </select>
      </Row>
      <Pair>
        <Row label="Line"><input type="number" min={0.8} max={2.5} step={0.05} value={bag.lineHeight ?? ''} onChange={(e) => set('lineHeight', num(e.target.value))} style={input} /></Row>
        <SizeField label="Spacing" value={bag.letterSpacing} unit={bag.letterSpacingUnit || 'px'} step={0.1} onValue={(v) => set('letterSpacing', v)} onUnit={(u) => set('letterSpacingUnit', u)} />
      </Pair>
      <Row label="Transform">
        <select value={bag.textTransform || 'none'} onChange={(e) => set('textTransform', e.target.value)} style={input}>
          <option value="none">None</option><option value="uppercase">UPPERCASE</option><option value="capitalize">Capitalize</option><option value="lowercase">lowercase</option>
        </select>
      </Row>
      <Pair>
        <Row label="Style"><select value={bag.fontStyle || 'normal'} onChange={(e) => set('fontStyle', e.target.value)} style={input}><option value="normal">Normal</option><option value="italic">Italic</option></select></Row>
        <Row label="Decoration"><select value={bag.textDecoration || 'none'} onChange={(e) => set('textDecoration', e.target.value)} style={input}><option value="none">None</option><option value="underline">Underline</option><option value="line-through">Line-through</option></select></Row>
      </Pair>
      <Row label="Align"><select value={bag.textAlign || ''} onChange={(e) => set('textAlign', e.target.value)} style={input}><option value="">Inherit</option><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select></Row>
      <Row label="Color"><input type="color" value={bag.color || '#14161c'} onChange={(e) => set('color', e.target.value)} /></Row>
      <Row label="Text shadow"><input value={bag.textShadow || ''} placeholder="0 1px 2px rgba(0,0,0,.25)" onChange={(e) => set('textShadow', e.target.value)} style={input} /></Row>
    </>
  )
}

function BackgroundFields({ bag, set }: { bag: StyleBag; set: (key: keyof StyleBag, value: unknown) => void }) {
  const kind = bag.bgType || 'classic'
  const slides = bag.bgSlideshow || []
  return (
    <>
      <Row label="Background Type">
        <select value={kind} onChange={(e) => set('bgType', e.target.value)} style={input}>
          <option value="classic">Classic</option>
          <option value="gradient">Gradient</option>
          <option value="video">Video</option>
          <option value="slideshow">Slideshow</option>
        </select>
      </Row>
      {kind === 'classic' || kind === 'gradient' || kind === 'video' ? (
        <Row label="Color"><input type="color" value={bag.background && bag.background !== 'transparent' ? bag.background : '#ffffff'} onChange={(e) => set('background', e.target.value)} /></Row>
      ) : null}
      {kind === 'classic' ? (
        <>
          <ImageField label="Image" value={bag.backgroundImage || ''} onChange={(url) => set('backgroundImage', url)} />
          <Row label="Position">
            <select value={bag.bgPosition || ''} onChange={(e) => set('bgPosition', e.target.value)} style={input}>
              {BG_POSITIONS.map((pos) => <option key={pos.value || 'default'} value={pos.value}>{pos.label}</option>)}
            </select>
          </Row>
          {bag.bgPosition === 'initial' ? (
            <>
              <SizeField label="X Position" value={bag.bgPosX ?? 0} unit={bag.bgPosXUnit || 'px'} onValue={(v) => set('bgPosX', v ?? 0)} onUnit={(u) => set('bgPosXUnit', u)} />
              <SizeField label="Y Position" value={bag.bgPosY ?? 0} unit={bag.bgPosYUnit || 'px'} onValue={(v) => set('bgPosY', v ?? 0)} onUnit={(u) => set('bgPosYUnit', u)} />
            </>
          ) : null}
          <Row label="Attachment">
            <select value={bag.bgAttachment || ''} onChange={(e) => set('bgAttachment', e.target.value)} style={input}>
              <option value="">Default</option>
              <option value="scroll">Scroll</option>
              <option value="fixed">Fixed</option>
            </select>
          </Row>
          {bag.bgAttachment === 'fixed' ? <p style={note}>Note: Attachment Fixed works best on desktop.</p> : null}
          <Row label="Repeat">
            <select value={bag.bgRepeat || ''} onChange={(e) => set('bgRepeat', e.target.value)} style={input}>
              <option value="">Default</option>
              <option value="no-repeat">No-repeat</option>
              <option value="repeat">Repeat</option>
              <option value="repeat-x">Repeat-x</option>
              <option value="repeat-y">Repeat-y</option>
            </select>
          </Row>
          <Row label="Display Size">
            <select value={bag.bgSize || ''} onChange={(e) => set('bgSize', e.target.value)} style={input}>
              <option value="">Default</option>
              <option value="auto">Auto</option>
              <option value="cover">Cover</option>
              <option value="contain">Contain</option>
              <option value="custom">Custom</option>
            </select>
          </Row>
          {bag.bgSize === 'custom' ? (
            <SizeField label="Width" value={bag.bgSizeCustom ?? 100} unit={bag.bgSizeCustomUnit || '%'} onValue={(v) => set('bgSizeCustom', v ?? 100)} onUnit={(u) => set('bgSizeCustomUnit', u)} />
          ) : null}
        </>
      ) : null}
      {kind === 'gradient' ? (
        <>
          <Pair>
            <Row label="Color"><input type="color" value={bag.gradientFrom || '#111217'} onChange={(e) => set('gradientFrom', e.target.value)} /></Row>
            <Row label="Location"><input type="number" min={0} max={100} value={bag.gradientFromStop ?? 0} onChange={(e) => set('gradientFromStop', Number(e.target.value))} style={input} /></Row>
          </Pair>
          <Pair>
            <Row label="Second Color"><input type="color" value={bag.gradientTo || '#f2295b'} onChange={(e) => set('gradientTo', e.target.value)} /></Row>
            <Row label="Location"><input type="number" min={0} max={100} value={bag.gradientToStop ?? 100} onChange={(e) => set('gradientToStop', Number(e.target.value))} style={input} /></Row>
          </Pair>
          <Row label="Type"><select value={bag.gradientType || 'linear'} onChange={(e) => set('gradientType', e.target.value)} style={input}><option value="linear">Linear</option><option value="radial">Radial</option></select></Row>
          {(bag.gradientType || 'linear') === 'linear' ? (
            <Row label="Angle"><input type="number" min={0} max={360} value={bag.gradientAngle ?? 180} onChange={(e) => set('gradientAngle', Number(e.target.value))} style={input} /></Row>
          ) : (
            <Row label="Position">
              <select value={bag.gradientPosition || 'center center'} onChange={(e) => set('gradientPosition', e.target.value)} style={input}>
                {BG_POSITIONS.filter((pos) => pos.value && pos.value !== 'initial').map((pos) => <option key={pos.value} value={pos.value}>{pos.label}</option>)}
              </select>
            </Row>
          )}
        </>
      ) : null}
      {kind === 'video' ? (
        <>
          <Row label="Video Link"><input value={bag.bgVideoLink || ''} placeholder="YouTube / Vimeo / mp4 URL" onChange={(e) => set('bgVideoLink', e.target.value)} style={input} /></Row>
          <Pair>
            <Row label="Start Time"><input type="number" min={0} placeholder="0" value={bag.bgVideoStart ?? ''} onChange={(e) => set('bgVideoStart', num(e.target.value))} style={input} /></Row>
            <Row label="End Time"><input type="number" min={0} placeholder="70" value={bag.bgVideoEnd ?? ''} onChange={(e) => set('bgVideoEnd', num(e.target.value))} style={input} /></Row>
          </Pair>
          <label style={check}><input type="checkbox" checked={Boolean(bag.bgPlayOnce)} onChange={(e) => set('bgPlayOnce', e.target.checked)} /> Play Once</label>
          <label style={check}><input type="checkbox" checked={Boolean(bag.bgPlayOnMobile)} onChange={(e) => set('bgPlayOnMobile', e.target.checked)} /> Play On Mobile</label>
          <ImageField label="Background Fallback" value={bag.bgVideoFallback || ''} onChange={(url) => set('bgVideoFallback', url)} />
        </>
      ) : null}
      {kind === 'slideshow' ? (
        <>
          {slides.map((url, index) => (
            <div key={`${url}-${index}`} style={{ marginBottom: 8 }}>
              <ImageField label={`Image ${index + 1}`} value={url} onChange={(next) => {
                const list = [...slides]
                list[index] = next
                set('bgSlideshow', list.filter(Boolean))
              }} />
              <button type="button" style={linkBtn} onClick={() => set('bgSlideshow', slides.filter((_, i) => i !== index))}>Remove</button>
            </div>
          ))}
          <button type="button" style={{ ...linkBtn, marginBottom: 8 }} onClick={() => set('bgSlideshow', [...slides, ''])}>Add Image</button>
          <Row label="Duration (ms)"><input type="number" min={500} value={bag.bgSlideshowDuration ?? 5000} onChange={(e) => set('bgSlideshowDuration', Number(e.target.value))} style={input} /></Row>
          <label style={check}><input type="checkbox" checked={bag.bgSlideshowLoop !== false} onChange={(e) => set('bgSlideshowLoop', e.target.checked)} /> Infinite Loop</label>
          <label style={check}><input type="checkbox" checked={Boolean(bag.bgSlideshowKenBurns)} onChange={(e) => set('bgSlideshowKenBurns', e.target.checked)} /> Ken Burns Effect</label>
        </>
      ) : null}
      <Row label="Overlay"><input type="color" value={bag.overlayColor || '#000000'} onChange={(e) => set('overlayColor', e.target.value)} /></Row>
      <Row label="Overlay %"><input type="number" min={0} max={100} value={bag.overlay ?? 0} onChange={(e) => set('overlay', Number(e.target.value))} style={input} /></Row>
      <Row label="Blend"><select value={bag.overlayBlend || 'normal'} onChange={(e) => set('overlayBlend', e.target.value)} style={input}><option value="normal">Normal</option><option value="multiply">Multiply</option><option value="overlay">Overlay</option><option value="darken">Darken</option></select></Row>
    </>
  )
}

function BorderFields({ bag, set }: { bag: StyleBag; set: (key: keyof StyleBag, value: unknown) => void }) {
  return (
    <>
      <Row label="Type"><select value={bag.borderStyle || 'none'} onChange={(e) => set('borderStyle', e.target.value)} style={input}><option value="none">None</option><option value="solid">Solid</option><option value="dashed">Dashed</option><option value="dotted">Dotted</option><option value="double">Double</option></select></Row>
      <Sides label="Width" value={bag.borderBox || (bag.borderWidth != null ? { t: bag.borderWidth, r: bag.borderWidth, b: bag.borderWidth, l: bag.borderWidth } : undefined)} unit={bag.borderUnit || 'px'} onChange={(box) => set('borderBox', box)} onUnit={(u) => set('borderUnit', u)} />
      <Row label="Color"><input type="color" value={bag.borderColor || '#e4e6eb'} onChange={(e) => set('borderColor', e.target.value)} /></Row>
      <Sides label="Radius" value={bag.radiusBox || (bag.radius != null ? { t: bag.radius, r: bag.radius, b: bag.radius, l: bag.radius } : undefined)} unit={bag.radiusUnit || 'px'} onChange={(box) => set('radiusBox', box)} onUnit={(u) => set('radiusUnit', u)} />
      <Row label="Shadow">
        <select value={bag.shadow || 'none'} onChange={(e) => set('shadow', e.target.value)} style={input}>
          <option value="none">None</option><option value="sm">Soft card</option><option value="md">Elevated</option><option value="lg">Deep</option><option value="custom">Custom</option>
        </select>
      </Row>
      {bag.shadow === 'custom' ? (
        <Pair>
          <Row label="X"><input type="number" value={bag.shadowX ?? 0} onChange={(e) => set('shadowX', Number(e.target.value))} style={input} /></Row>
          <Row label="Y"><input type="number" value={bag.shadowY ?? 8} onChange={(e) => set('shadowY', Number(e.target.value))} style={input} /></Row>
          <Row label="Blur"><input type="number" value={bag.shadowBlur ?? 24} onChange={(e) => set('shadowBlur', Number(e.target.value))} style={input} /></Row>
          <Row label="Spread"><input type="number" value={bag.shadowSpread ?? 0} onChange={(e) => set('shadowSpread', Number(e.target.value))} style={input} /></Row>
        </Pair>
      ) : null}
      {bag.shadow === 'custom' ? <Row label="Shadow color"><input type="color" value={bag.shadowColor || '#14161c'} onChange={(e) => set('shadowColor', e.target.value)} /></Row> : null}
    </>
  )
}

function HoverFields({ bag, set }: { bag: StyleBag; set: (key: keyof StyleBag, value: unknown) => void }) {
  const hover = bag.hover || {}
  const write = (patch: Partial<HoverStyle>) => set('hover', { ...hover, ...patch })
  return (
    <>
      <Row label="Background"><input type="color" value={hover.background || '#14161c'} onChange={(e) => write({ background: e.target.value })} /></Row>
      <Row label="Text"><input type="color" value={hover.color || '#ffffff'} onChange={(e) => write({ color: e.target.value })} /></Row>
      <Row label="Border"><input type="color" value={hover.borderColor || '#14161c'} onChange={(e) => write({ borderColor: e.target.value })} /></Row>
      <Row label="Scale"><input type="number" step={0.01} min={0.9} max={1.2} value={hover.scale ?? 1} onChange={(e) => write({ scale: Number(e.target.value) })} style={input} /></Row>
      <Row label="Lift px"><input type="number" min={0} max={24} value={hover.lift ?? 0} onChange={(e) => write({ lift: Number(e.target.value) })} style={input} /></Row>
      <Row label="Duration"><input type="number" min={0} max={2} step={0.05} value={hover.duration ?? 0.25} onChange={(e) => write({ duration: Number(e.target.value) })} style={input} /></Row>
    </>
  )
}

function SizeField({
  label,
  value,
  unit,
  onValue,
  onUnit,
  placeholder,
  step,
}: {
  label: string
  value?: number
  unit: SizeUnit
  onValue: (value: number | undefined) => void
  onUnit: (unit: SizeUnit) => void
  placeholder?: string
  step?: number
}) {
  return (
    <Row label={label}>
      <div style={sizeRow}>
        <input
          type="number"
          step={step}
          placeholder={placeholder}
          value={value ?? ''}
          onChange={(e) => onValue(num(e.target.value))}
          style={{ ...input, flex: 1, minWidth: 0 }}
        />
        <select value={unit} onChange={(e) => onUnit(e.target.value as SizeUnit)} style={unitSelect} aria-label={`${label} unit`}>
          {SIZE_UNITS.map((item) => <option key={item} value={item}>{item}</option>)}
        </select>
      </div>
    </Row>
  )
}

function Sides({
  label,
  value,
  unit,
  onChange,
  onUnit,
}: {
  label: string
  value?: Box
  unit: SizeUnit
  onChange: (box: Box) => void
  onUnit: (unit: SizeUnit) => void
}) {
  const [linked, setLinked] = useState(true)
  const box = value || { t: 0, r: 0, b: 0, l: 0 }
  const write = (side: keyof Box, next: number) => {
    onChange(linked ? { t: next, r: next, b: next, l: next } : { ...box, [side]: next })
  }
  return (
    <div style={{ marginBottom: 8 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8 }}>
        <span style={{ fontSize: 12, fontWeight: 700 }}>{label}</span>
        <div style={{ display: 'flex', alignItems: 'center', gap: 6 }}>
          <select value={unit} onChange={(e) => onUnit(e.target.value as SizeUnit)} style={unitSelect} aria-label={`${label} unit`}>
            {SIZE_UNITS.map((item) => <option key={item} value={item}>{item}</option>)}
          </select>
          <button type="button" onClick={() => setLinked((v) => !v)} style={linkBtn}>{linked ? 'Linked' : 'Unlinked'}</button>
        </div>
      </div>
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 6, marginTop: 6 }}>
        {(['t', 'r', 'b', 'l'] as const).map((side) => (
          <input key={side} type="number" aria-label={`${label} ${side}`} value={box[side] ?? 0} onChange={(e) => write(side, Number(e.target.value || 0))} style={input} />
        ))}
      </div>
    </div>
  )
}

function Fold({ title, open, onToggle, children }: { title: string; open: boolean; onToggle: () => void; children: ReactNode }) {
  return (
    <div style={{ borderBottom: '1px solid #333438' }}>
      <button type="button" onClick={onToggle} style={foldBtn}><span>{title}</span><span>{open ? '–' : '+'}</span></button>
      {open ? <div style={{ paddingBottom: 8 }}>{children}</div> : null}
    </div>
  )
}

function Row({ label, children, on }: { label: string; children: ReactNode; on?: boolean }) {
  return (
    <label style={{ display: 'grid', gridTemplateColumns: '40% 60%', gap: 8, alignItems: 'center', marginBottom: 8, fontSize: 12 }}>
      <span style={{ color: on ? '#f0abfc' : '#9da5ae' }}>{label}</span>
      {children}
    </label>
  )
}

function Pair({ children }: { children: ReactNode }) {
  return <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }}>{children}</div>
}

function num(value: string): number | undefined {
  return value === '' ? undefined : Number(value)
}

const input: CSSProperties = { width: '100%', boxSizing: 'border-box', background: '#141517', color: '#f3f4f6', border: '1px solid #34383e', borderRadius: 3, minHeight: 28, padding: '4px 8px', font: 'inherit' }
const foldBtn: CSSProperties = { width: '100%', display: 'flex', justifyContent: 'space-between', padding: '10px 8px', border: 0, background: '#26292e', color: '#d5d8dc', fontWeight: 700, fontSize: 12, cursor: 'pointer' }
const switcher: CSSProperties = { display: 'flex', gap: 2, padding: 2, background: '#141517', border: '1px solid #34383e', borderRadius: 3, marginBottom: 10 }
const pill = (on: boolean): CSSProperties => ({ flex: 1, border: 0, borderRadius: 2, padding: '4px 0', fontWeight: 700, fontSize: 12, cursor: 'pointer', background: on ? '#34383e' : 'transparent', color: on ? '#f0abfc' : '#9da5ae' })
const linkBtn: CSSProperties = { border: 0, background: 'transparent', color: '#f0abfc', fontSize: 12, cursor: 'pointer' }
const hint: CSSProperties = { margin: '0 0 10px', fontSize: 12, fontWeight: 700, color: '#f0abfc', letterSpacing: '0.02em' }
const note: CSSProperties = { margin: '0 0 8px', fontSize: 11, color: '#9da5ae', lineHeight: 1.35 }
const check: CSSProperties = { display: 'flex', gap: 8, alignItems: 'center', margin: '6px 0 10px', fontSize: 12, color: '#d5d8dc' }
const sizeRow: CSSProperties = { display: 'flex', gap: 6, alignItems: 'center', width: '100%' }
const unitSelect: CSSProperties = { width: 64, flexShrink: 0, boxSizing: 'border-box', background: '#141517', color: '#f3f4f6', border: '1px solid #34383e', borderRadius: 3, minHeight: 28, padding: '4px 4px', font: 'inherit' }
