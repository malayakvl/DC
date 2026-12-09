import { setSubDiagnosis } from '@/Redux/Formula';
import { excludeToothEffect } from '@/Constants';

export interface SetupToothDiagnozeParams {
  tooth: Record<string, any>;
  diagnoze: string;
  subdiagnoze: string;
  dispatch: any;
  vinirColor?: string;
  ceramicCrownColor?: string;
  mceramicCrownColor?: string;
  metalicCrownColor?: string;
  zirconiaCrownColor?: string;
  wsDefectColor?: string;
}

const toggleColorDiagnoze = (
  next: Record<string, any>,
  flagKey: string,
  colorKey: string,
  incomingColor?: string
) => {
  const isEnabled = Boolean(next[flagKey]);
  const currentColor = next[colorKey];

  if (!isEnabled && (!currentColor || currentColor === '')) {
    next[flagKey] = true;
    next[colorKey] = incomingColor || '';
  } else if (isEnabled && currentColor !== incomingColor) {
    next[colorKey] = incomingColor || '';
  } else {
    next[flagKey] = false;
    next[colorKey] = '';
  }
};

export function applyToothDiagnoze({
  tooth,
  diagnoze,
  subdiagnoze,
  dispatch,
  vinirColor,
  ceramicCrownColor,
  mceramicCrownColor,
  metalicCrownColor,
  zirconiaCrownColor,
  wsDefectColor,
}: SetupToothDiagnozeParams): Record<string, any> {
  console.log('diagnoze', diagnoze);
  console.log('tooth', tooth);
  // Клонуємо об'єкт зуба, щоб ніколи не мутувати Redux-стейт напряму
  const next: Record<string, any> = { ...tooth };

  if (!excludeToothEffect.includes(diagnoze)) {
    next.show = true;
    next.active = true;
  }

  switch (diagnoze) {
    case 'paradont_health':
      next.parodontit = false;
      next.parodontit_stage = '';
      next.paradont_health = !next.paradont_health;
      break;

    case 'inflamed_gums':
      next.significantly_gums = false;
      next.inflamed_gums = !next.inflamed_gums;
      break;

    case 'no_inflammatory_process':
      next.significantly_gums = false;
      next.inflamed_gums = false;
      break;

    case 'significantly_gums':
      next.inflamed_gums = false;
      next.significantly_gums = !next.significantly_gums;
      break;

    case 'change_color':
      next.change_color = !next.change_color;
      break;

    case 'fissure':
      next.fissure = !next.fissure;
      break;

    case 'caries':
      next.caries = !next.caries;
      break;

    case 'cervical_caries':
      next.cervical_caries = !next.cervical_caries;
      break;

    case 'wedge_shaped_defect':
      next.wedge_shaped_defect = !next.wedge_shaped_defect;
      break;

    case 'tartar':
      next.tartar = !next.tartar;
      break;

    case 'pulpit':
      next.pulpit = !next.pulpit;
      next.channel_class = next.pulpit ? 'pulpit' : '';
      break;

    case 'channel_not_sealed':
      next.channel_not_sealed = !next.channel_not_sealed;
      next.channel_class = next.channel_not_sealed ? 'channel-not-sealed' : '';
      break;

    case 'channel_top_sealed':
      next.channel_top_sealed = !next.channel_top_sealed;
      next.channel_class = next.channel_top_sealed ? 'channel-top-sealed' : '';
      break;

    case 'channel_part_sealed':
      next.channel_part_sealed = !next.channel_part_sealed;
      next.channel_class = next.channel_part_sealed ? 'channel-part-sealed' : '';
      break;

    case 'periodontit':
      if (next.periodontit_stage !== subdiagnoze) {
        next.periodontit_stage = subdiagnoze;
        next.periodontit = true;
      } else {
        next.periodontit = !next.periodontit;
      }
      next.channel_class = next.periodontit ? 'periodontit' : '';
      if (!next.periodontit) {
        dispatch(setSubDiagnosis(''));
      }
      break;

    case 'seal':
      next.seal = !next.seal;
      break;

    case 'seal_cervical':
      toggleColorDiagnoze(next, 'seal_cervical', 'seal_cervical_color', wsDefectColor);
      break;

    case 'vinir':
      toggleColorDiagnoze(next, 'vinir', 'vinir_color', vinirColor);
      break;

    case 'temporary_crown':
      next.temporary_crown = !next.temporary_crown;
      break;

    case 'ceramic_crown':
      toggleColorDiagnoze(next, 'ceramic_crown', 'ceramic_crown_color', ceramicCrownColor);
      break;

    case 'mceramic_crown':
      toggleColorDiagnoze(next, 'mceramic_crown', 'mceramic_crown_color', mceramicCrownColor);
      break;

    case 'metalic_crown':
      toggleColorDiagnoze(next, 'metalic_crown', 'metalic_crown_color', metalicCrownColor);
      break;

    case 'zirconia_crown':
      toggleColorDiagnoze(next, 'zirconia_crown', 'zirconia_crown_color', zirconiaCrownColor);
      break;

    case 'pin':
      next.pin = !next.pin;
      break;

    case 'culttab':
      next.culttab = !next.culttab;
      break;

    case 'abutment':
      next.abutment = !next.abutment;
      break;

    case 'shaper':
      next.shaper = !next.shaper;
      break;

    case 'implant':
      next.implant = !next.implant;
      break;

    case 'apex':
      next.apex = !next.apex;
      break;

    case 'absent':
      next.absent = !next.absent;
      break;

    case 'parodontit':
      next.paradont_health = false;
      if (next.parodontit) {
        if (next.parodontit_stage === subdiagnoze) {
          next.parodontit = false;
          next.active = false;
        } else {
          next.parodontit = true;
          next.parodontit_stage = subdiagnoze;
        }
      } else {
        next.parodontit = true;
        next.parodontit_stage = subdiagnoze;
        next.active = true;
      }
      break;

    default:
      break;
  }

  return next;
}
