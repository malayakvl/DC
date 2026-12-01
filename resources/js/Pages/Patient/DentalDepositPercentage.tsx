import { useMemo } from 'react';

const teeth = [
  '18',
  '17',
  '16',
  '15',
  '14',
  '13',
  '12',
  '11',
  '21',
  '22',
  '23',
  '24',
  '25',
  '26',
  '27',
  '28',
  '48',
  '47',
  '46',
  '45',
  '44',
  '43',
  '42',
  '41',
  '31',
  '32',
  '33',
  '34',
  '35',
  '36',
  '37',
  '38',
] as const;

type ToothCode = (typeof teeth)[number];

interface ToothDepositItem {
  dentaldeposit_vest_st1: boolean;
  dentaldeposit_vest_st2: boolean;
  dentaldeposit_vest_st3: boolean;
  dentaldeposit_oral_st1: boolean;
  dentaldeposit_oral_st2: boolean;
  dentaldeposit_oral_st3: boolean;
  status: string | null;
}

type DentalDepositMap = Record<string, ToothDepositItem>;

interface DentalDepositPercentageProps {
  pDia?: Record<string, any> | null;
}

const collectDentalDepositData = (pDia?: Record<string, any> | null): DentalDepositMap => {
  const data: DentalDepositMap = {};
  const source = pDia ?? {};

  teeth.forEach((tooth: ToothCode) => {
    const toothKey = `tooth${tooth}`;
    const rawTooth = source[toothKey] || {};

    data[tooth] = {
      dentaldeposit_vest_st1: Boolean(rawTooth.dentaldeposit_vest_st1),
      dentaldeposit_vest_st2: Boolean(rawTooth.dentaldeposit_vest_st2),
      dentaldeposit_vest_st3: Boolean(rawTooth.dentaldeposit_vest_st3),
      dentaldeposit_oral_st1: Boolean(rawTooth.dentaldeposit_oral_st1),
      dentaldeposit_oral_st2: Boolean(rawTooth.dentaldeposit_oral_st2),
      dentaldeposit_oral_st3: Boolean(rawTooth.dentaldeposit_oral_st3),
      status: rawTooth.status ?? null,
    };
  });

  return data;
};

const DentalDepositPercentage = ({ pDia }: DentalDepositPercentageProps) => {
  const totalPercentage = useMemo(() => {
    const data = collectDentalDepositData(pDia);
    let totalPoints = 0;
    const totalPossiblePoints = teeth.length * 2; // 64 точки

    teeth.forEach((tooth) => {
      const item = data[tooth];
      if (!item || item.status === 'implant') return;

      const vestibularPoints = Math.max(
        item.dentaldeposit_vest_st1 ? 0 : 0,
        item.dentaldeposit_vest_st2 ? 0.833 : 0,
        item.dentaldeposit_vest_st3 ? 1 : 0
      );
      const oralPoints = Math.max(
        item.dentaldeposit_oral_st1 ? 0 : 0,
        item.dentaldeposit_oral_st2 ? 0.833 : 0,
        item.dentaldeposit_oral_st3 ? 1 : 0
      );

      if (tooth === '18' || tooth === '17') {
        totalPoints += vestibularPoints + oralPoints;
      }
    });

    return ((totalPoints / totalPossiblePoints) * 100).toFixed(2);
  }, [pDia]);

  return <b>{totalPercentage}%</b>;
};

export default DentalDepositPercentage;
