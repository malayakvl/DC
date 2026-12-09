import type { ToothZone } from './geometry/tooth48';

export function getToothVisualState(
  tooth: Record<string, any>,
  diagnozis: string,
  allTeeth: boolean,
  isHovered: boolean
) {
  const hasCrown =
    tooth.temporary_crown ||
    tooth.ceramic_crown ||
    tooth.mceramic_crown ||
    tooth.metalic_crown ||
    tooth.zirconia_crown;

  const isImplantLike = tooth.implant || tooth.shaper;
  const isProstheticOrApex =
    tooth.culttab || tooth.abutment || tooth.implant || tooth.shaper || tooth.apex;

  const isActive = !tooth.absent && (tooth.show || allTeeth || isHovered);

  const crownClasses = [
    tooth.temporary_crown ? 'tooth-crown-temporary' : '',
    'tooth-restoration',
    tooth.ceramic_crown_color,
    tooth.mceramic_crown_color,
    tooth.metalic_crown_color,
    tooth.zirconia_crown_color,
  ]
    .filter(Boolean)
    .join(' ');

  const getZoneClassName = (zone: ToothZone, baseClass: string) =>
    [
      'tooth-zone',
      baseClass,
      ['caries', 'seal'].includes(diagnozis) ? 'is-editable' : '',
      tooth[`caries_${zone}`] ? 'tooth-caries' : '',
      tooth[`seal_${zone}`] ? `tooth-restoration ${tooth[`seal_${zone}_color`] || ''}` : '',
    ]
      .filter(Boolean)
      .join(' ');

  return { hasCrown, isImplantLike, isProstheticOrApex, isActive, crownClasses, getZoneClassName };
}
