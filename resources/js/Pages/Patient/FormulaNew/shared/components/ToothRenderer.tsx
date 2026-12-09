import React, { useId } from 'react';
import ToothTooltip, { useToothTooltip } from './ToothTooltip';
import PeriodontitisLayer from './PeriodontitisLayer';
import type { ToothGeometry, ToothZone } from '../geometry/tooth48';
import { useToothDiagnosis } from '../hooks/useToothDiagnosis';
import { getToothVisualState } from '../diagnosis.helpers';

const MIRROR_AXIS_X = 1048.95;
// Fine positioning in SVG viewBox units, independent of the source geometry.
const MIRROR_OFFSETS: Partial<Record<number, number>> = {
  21: -30,
  22: -53,
  23: -23,
  24: -29,
  25: -34,
  26: 8,
  27: 0,
  28: -40,
  31: -43,
  32: -31,
  33: -47,
  34: -26,
  35: -27,
  36: -12,
  37: -19,
  38: -10,
};

// Additional offsets in global SVG coordinates, per projection.
const VIEW_OFFSETS: Partial<Record<number, { top?: number; common?: number }>> = {
  31: { top: 0, common: -10 },
  32: { top: 0, common: -15 },
  33: { top: 0, common: 20 },
  84: { top: -20, common: -30 },
  83: { top: -20, common: -40 },
  82: { top: -20, common: -30 },
  81: { top: -40, common: -40 },
  71: { top: -10, common: -15 },
  72: { top: -10, common: -15 },
  73: { top: -10, common: -10 },
  74: { top: -10, common: 25 },
  75: { top: -40, common: 0 },
};

interface Props {
  number: number;
  geometry: ToothGeometry;
  mirrored?: boolean;
  periodontitisLayer?: React.ReactNode;
}

export default function ToothRenderer({
  number,
  geometry,
  mirrored = false,
  periodontitisLayer,
}: Props) {
  const {
    readOnly,
    visibleInView,
    isPrimary,
    modeMatches,
    counterpartTooth,
    tooth,
    diagnozis,
    teethType,
    selectedTooth,
    allTeeth,
    isHovered,
    handleZoneClick,
    handleToothClick,
    handleHover,
  } = useToothDiagnosis(number);
  const { hasCrown, isImplantLike, isProstheticOrApex, isActive, crownClasses, getZoneClassName } =
    getToothVisualState(
      tooth,
      diagnozis,
      allTeeth && modeMatches && !counterpartTooth?.show,
      isHovered
    );
  const {
    LABEL_X,
    LABEL_Y,
    OCCLUSAL_CONTOUR,
    OCCLUSAL_INNER_FIELD,
    OCCLUSAL_ZONES,
    FISSURE_PATHS,
    LATERAL_CROWN_CONTOUR,
    FUSED_ROOTS_CONTOUR,
    ROOT_PULP_CONTOUR,
    CROWN_DISCOLORATION_CONTOUR,
    LATERAL_RIDGE_PATHS,
    LATERAL_ZONES,
    PULP_CHAMBER_CONTOUR,
    commonTransform: sourceCommonTransform,
    topTransform: sourceTopTransform,
    detailPath1,
    detailPath2,
    detailPath3,
    detailPath4,
    detailPath5,
    detailPath6,
    detailPath7,
    detailPath8,
    detailPath9,
    detailPath10,
    detailPath11,
  } = geometry;
  const offsetX = mirrored ? (MIRROR_OFFSETS[number] ?? 0) : 0;
  const viewOffsets = VIEW_OFFSETS[number];
  const mirrorTransform = (extra: number) =>
    `translate(${2 * MIRROR_AXIS_X + offsetX + extra}, 0) scale(-1, 1)`;
  const topTransform = mirrored
    ? `${mirrorTransform(viewOffsets?.top ?? 0)} ${sourceTopTransform}`
    : `translate(${viewOffsets?.top ?? 0}, 0) ${sourceTopTransform}`;
  const commonTransform = mirrored
    ? `${mirrorTransform(viewOffsets?.common ?? 0)} ${sourceCommonTransform}`
    : `translate(${viewOffsets?.common ?? 0}, 0) ${sourceCommonTransform}`;
  const labelX = mirrored ? 2 * MIRROR_AXIS_X - LABEL_X : LABEL_X;
  // Existing Redux left/right keys refer to the visible sides of the diagram.
  const visibleZone = (key: ToothZone): ToothZone =>
    !mirrored ? key : key === 'left' ? 'right' : key === 'right' ? 'left' : key;
  const visibleZoneClass = (key: ToothZone, className: string) =>
    mirrored && (key === 'left' || key === 'right')
      ? className.replace(/\b(left|right)\b/g, (side) => (side === 'left' ? 'right' : 'left'))
      : className;
  const canalGradientId = `canal-${number}-${useId().replace(/[^a-zA-Z0-9_-]/g, '')}`;
  const tooltip = useToothTooltip(
    readOnly ? visibleInView : !diagnozis && (modeMatches || Boolean(tooth.show)),
    readOnly
  );

  if (readOnly && !visibleInView) return null;

  return (
    <>
      <g
        onPointerEnter={(e) => {
          tooltip.enter(e);
        }}
        onPointerLeave={tooltip.leave}
        onPointerUp={tooltip.tap}
        id={String(number)}
        className={`tooth-number-active ${!readOnly && !modeMatches ? 'hide-number' : ''}`}
      >
        <text
          transform={`matrix(1 0 0 1 ${labelX} ${LABEL_Y})`}
          textAnchor={mirrored ? 'end' : undefined}
          className={`st3 st4 st5 ${selectedTooth === number ? 'num-active' : ''}`}
        >
          {number}
        </text>
      </g>
      {/*UNDERLAY*/}
      <g
        id={`TH-${number}`}
        className={`tooth-unified ${isPrimary ? 'f-tooth-init-milk' : 'f-tooth-init'} ${(readOnly ? !tooth.absent : isActive) ? 'f-tooth-active' : ''} ${teethType}`}
        style={
          !readOnly && isPrimary && !modeMatches && !tooth.show ? { display: 'none' } : undefined
        }
        onPointerEnter={tooltip.enter}
        onPointerLeave={tooltip.leave}
        onPointerUp={tooltip.tap}
        onClick={handleToothClick}
        onMouseEnter={() => handleHover(true)}
        onMouseLeave={() => handleHover(false)}
      >
        {tooth.absent && modeMatches && diagnozis === 'absent' && (
          <g
            className="tooth-hit-area"
            style={{ visibility: 'visible', pointerEvents: 'all', cursor: 'pointer' }}
          >
            <path
              transform={topTransform}
              d={OCCLUSAL_CONTOUR}
              style={{ fill: 'transparent', stroke: 'none', pointerEvents: 'all' }}
            />
            <path
              transform={commonTransform}
              d={LATERAL_CROWN_CONTOUR}
              style={{ fill: 'transparent', stroke: 'none', pointerEvents: 'all' }}
            />
            <path
              transform={commonTransform}
              d={FUSED_ROOTS_CONTOUR}
              style={{ fill: 'transparent', stroke: 'none', pointerEvents: 'all' }}
            />
          </g>
        )}
        <defs>
          <mask
            id={`underlay-top-mask-${canalGradientId}`}
            maskUnits="userSpaceOnUse"
            maskContentUnits="userSpaceOnUse"
            x="-100"
            y="-100"
            width="320"
            height="520"
            style={{ maskType: 'luminance' }}
          >
            <rect x="-100" y="-100" width="320" height="520" fill="white" />
            <path d={OCCLUSAL_CONTOUR} style={{ fill: 'black', stroke: 'none' }} />
          </mask>
          <mask
            id={`underlay-common-mask-${canalGradientId}`}
            maskUnits="userSpaceOnUse"
            maskContentUnits="userSpaceOnUse"
            x="-100"
            y="-100"
            width="320"
            height="520"
            style={{ maskType: 'luminance' }}
          >
            <rect x="-100" y="-100" width="320" height="520" fill="white" />
            <path d={LATERAL_CROWN_CONTOUR} style={{ fill: 'black', stroke: 'none' }} />
            <path d={FUSED_ROOTS_CONTOUR} style={{ fill: 'black', stroke: 'none' }} />
          </mask>
        </defs>

        <g
          className="top-view"
          transform={topTransform}
          style={{ visibility: tooth.absent ? 'hidden' : 'inherit' }}
        >
          <g
            className={`underlay ${selectedTooth === number ? 'selected' : ''}`}
            pointerEvents="none"
          >
            <g mask={`url(#underlay-top-mask-${canalGradientId})`}>
              <path d={OCCLUSAL_CONTOUR} style={{ vectorEffect: 'none' }} />
            </g>
          </g>
          {!isProstheticOrApex && (
            // ЗУБ СВЕРХУ ВСЯ ПОЛОСТЬ
            <>
              <path
                className={`tooth-enamel ${tooth.change_color ? 'tooth-discolored' : ''}`}
                d={OCCLUSAL_CONTOUR}
                fill="#ffffff"
                strokeWidth="1.4"
              />
              <path
                d={OCCLUSAL_INNER_FIELD}
                fill="#fffbeb"
                stroke="#e5e7eb"
                strokeWidth="0.8"
                className={`tooth-dentin ${tooth.change_color ? 'tooth-discolored' : ''}`}
              />
            </>
          )}

          {tooth.apex && (
            <g className="pulp">
              <path className="change-color apex" d={OCCLUSAL_CONTOUR} fill="#ffffff" />
              {geometry.rootApices.length === 1 ? (
                <circle cx="60" cy="60" r="8" fill="#e80808" />
              ) : (
                <>
                  <circle cx="45" cy="46" r="7.5" fill="#e80808" />
                  <circle cx="75" cy="46" r="7.5" fill="#e80808" />
                  <circle cx="60" cy="74" r="8" fill="#e80808" />
                </>
              )}
            </g>
          )}

          {isImplantLike && (
            <g className="implant">
              <circle className="st48" cx="60" cy="60" r="28" />
              <circle className="st50 st51" cx="60" cy="60" r="18" />
              <path className="st52" d={detailPath1} />
            </g>
          )}

          {(tooth.abutment || tooth.culttab) && (
            <g className={tooth.abutment ? 'abutment' : 'stump'}>
              <path className="st47" d={OCCLUSAL_CONTOUR} />
              <path className="st47" d={OCCLUSAL_INNER_FIELD} />
              {tooth.abutment && <circle className="st45" cx="60" cy="60" r="12" />}
            </g>
          )}

          {tooth.pin && (
            <g className="pin">
              <circle cx="60" cy="60" r="10.5" fill="#1f2937" />
            </g>
          )}

          {tooth.tartar && (
            <g className="tartar">
              <path className="tooth-tartar" fillRule="evenodd" d={detailPath2} />
            </g>
          )}

          {!isProstheticOrApex && (
            <g className="header caries-filling">
              {OCCLUSAL_ZONES.map(({ key, d, className }) => (
                <path
                  key={key}
                  className={getZoneClassName(visibleZone(key), visibleZoneClass(key, className))}
                  d={d}
                  style={{
                    pointerEvents: ['caries', 'seal'].includes(diagnozis) ? 'all' : 'none',
                  }}
                  onClick={(e) => handleZoneClick(e, visibleZone(key))}
                />
              ))}
            </g>
          )}

          {tooth.vinir && (
            <g className="vinir">
              <path className={`tooth-restoration ${tooth.vinir_color || ''}`} d={detailPath3} />
            </g>
          )}

          {hasCrown && (
            <g className="crown">
              <path className={crownClasses} d={OCCLUSAL_CONTOUR} />
            </g>
          )}

          {!isProstheticOrApex && (
            <g className="fissures">
              {FISSURE_PATHS.map((d, idx) => (
                <path
                  key={idx}
                  className={`tooth-fissure ${tooth.fissure ? 'is-active' : ''}`}
                  d={d}
                />
              ))}
            </g>
          )}
        </g>

        <g
          className="common-view"
          transform={commonTransform}
          style={{ visibility: tooth.absent ? 'hidden' : 'inherit' }}
        >
          <g
            className={`underlay ${selectedTooth === number ? 'selected' : ''}`}
            pointerEvents="none"
          >
            <g mask={`url(#underlay-common-mask-${canalGradientId})`}>
              <path d={LATERAL_CROWN_CONTOUR} style={{ vectorEffect: 'none' }} />
              <path d={FUSED_ROOTS_CONTOUR} style={{ vectorEffect: 'none' }} />
            </g>
          </g>
          <defs>
            <linearGradient
              id={canalGradientId}
              x1="0%"
              x2="0%"
              y1={geometry.canalDirection === 'down' ? '0%' : '100%'}
              y2={geometry.canalDirection === 'down' ? '100%' : '0%'}
            >
              <stop offset="60%" stopColor="var(--tooth-sealed)" />
              <stop offset="60%" stopColor="var(--tooth-unsealed)" />
            </linearGradient>
          </defs>
          {!isImplantLike &&
            !tooth.abutment &&
            !tooth.absent &&
            (periodontitisLayer ?? (
              <PeriodontitisLayer
                stage={tooth.periodontit_stage}
                apices={geometry.rootApices}
                direction={geometry.canalDirection}
              />
            ))}
          {/*APEX BLOCK*/}
          {!isImplantLike && !tooth.abutment && (
            <g className="dentin">
              <path
                className={`${tooth.change_color ? 'tooth-discolored' : 'tooth-root'}`}
                d={FUSED_ROOTS_CONTOUR}
              />
            </g>
          )}

          <g className="pulp">
            <path
              className={`tooth-pulp ${tooth.channel_part_sealed ? 'is-partially-sealed' : tooth.channel_top_sealed ? 'is-sealed' : tooth.channel_not_sealed ? 'is-unsealed' : tooth.pulpit || tooth.periodontit ? 'is-inflamed' : ''}`}
              style={tooth.channel_part_sealed ? { fill: `url(#${canalGradientId})` } : undefined}
              d={ROOT_PULP_CONTOUR}
            />
            <path
              d={PULP_CHAMBER_CONTOUR}
              className={`tooth-pulp ${tooth.pulpit ? 'is-inflamed' : ''}`}
              fillOpacity={1}
              pointerEvents="none"
            />
          </g>

          {tooth.pin && (
            <g className="pin">
              <path className="st57" d={detailPath4} style={{ fill: '#dbd9d3' }} />
            </g>
          )}

          {tooth.culttab && (
            <g className="stump">
              <path className="tooth-metal" d={detailPath5} />
              <path className="tooth-metal" d={detailPath6} />
            </g>
          )}

          {tooth.abutment && (
            <g className="abutment">
              <path className="tooth-metal" d={detailPath7} />
              <path className="tooth-metal" d={detailPath8} />
            </g>
          )}

          {(tooth.abutment || isImplantLike) && (
            <g className="implant">
              <path className="tooth-metal" d={detailPath9} />
              <line
                className="tooth-metal-detail"
                x1="41"
                y1={geometry.canalDirection === 'up' ? 98 : 104}
                x2="79"
                y2={geometry.canalDirection === 'up' ? 92 : 110}
              />
              <line
                className="tooth-metal-detail"
                x1="42"
                y1={geometry.canalDirection === 'up' ? 82 : 120}
                x2="78"
                y2={geometry.canalDirection === 'up' ? 76 : 126}
              />
              <line
                className="tooth-metal-detail"
                x1="44"
                y1={geometry.canalDirection === 'up' ? 66 : 136}
                x2="76"
                y2={geometry.canalDirection === 'up' ? 60 : 142}
              />
              <line
                className="tooth-metal-detail"
                x1="46"
                y1={geometry.canalDirection === 'up' ? 50 : 152}
                x2="74"
                y2={geometry.canalDirection === 'up' ? 44 : 158}
              />
            </g>
          )}
          {/*КОРОНКА ЗУБА*/}
          {!isProstheticOrApex && (
            <g className="toutline">
              <path
                fill="#ffffff"
                className="tooth-enamel"
                d={LATERAL_CROWN_CONTOUR}
                strokeWidth="1.4"
              />
              <path
                d={CROWN_DISCOLORATION_CONTOUR}
                className={`${tooth.change_color ? 'tooth-discolored' : 'tooth-dentin'}`}
                pointerEvents="none"
              />
              <g className="cusp-ridges" pointerEvents="none">
                {LATERAL_RIDGE_PATHS.map((d) => (
                  <path
                    key={d}
                    d={d}
                    fill="none"
                    stroke={tooth.change_color ? '#8f887a' : '#cbd5e1'}
                    strokeWidth="0.75"
                    strokeLinecap="round"
                    vectorEffect="non-scaling-stroke"
                  />
                ))}
              </g>
            </g>
          )}

          {!tooth.culttab && !tooth.abutment && (
            <g className="wedge-shaped">
              <path
                className={`st7 ${tooth.cervical_caries ? 'cervical-caries' : ''} st60 ${
                  tooth.wedge_shaped_defect ? 'shaped-defect-stroke' : ''
                } ${tooth.seal_cervical ? 'seal-cervical-stroke' : ''} ${
                  tooth.seal_cervical_color || ''
                }`}
                d={detailPath10}
              />
            </g>
          )}

          {tooth.tartar && (
            <g className="tartar">
              <path className="tooth-tartar" d={detailPath11} />
            </g>
          )}

          {!isProstheticOrApex && (
            <g className="header caries-filling">
              {LATERAL_ZONES.map(({ key, d, className }) => (
                <path
                  key={key}
                  className={getZoneClassName(visibleZone(key), visibleZoneClass(key, className))}
                  d={d}
                  style={{
                    pointerEvents: ['caries', 'seal'].includes(diagnozis) ? 'all' : 'none',
                  }}
                  onClick={(e) => handleZoneClick(e, visibleZone(key))}
                />
              ))}
            </g>
          )}

          {tooth.vinir && (
            <g className="vinir">
              <path
                className={`tooth-restoration ${tooth.vinir_color || ''}`}
                d={LATERAL_CROWN_CONTOUR}
              />
            </g>
          )}

          {hasCrown && (
            <g className="crown">
              <path className={crownClasses} d={LATERAL_CROWN_CONTOUR} />
            </g>
          )}
        </g>
      </g>
      {tooltip.point && <ToothTooltip number={number} tooth={tooth} point={tooltip.point} />}
    </>
  );
}
