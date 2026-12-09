import React from 'react';
import PSRView from './PSRNew/PSRView';

export default function ViewPSR({ psrData }: { psrData: any }) {
  const psr = typeof psrData?.psr === 'string' ? JSON.parse(psrData.psr) : psrData?.psr;

  return (
    <div className="py-0 w-full">
      <div className="w-full scroll-x">
        <PSRView
          data={
            psr ?? {
              values: [],
              stars: [],
              minuses: [],
            }
          }
        />
      </div>
    </div>
  );
}
