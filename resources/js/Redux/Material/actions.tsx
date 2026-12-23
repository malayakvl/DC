import { createAction } from 'redux-actions';
import axios from 'axios';

export const emptyUnitAction = createAction('material/REMOVE_UNIT_AUTOCOMPLETE');
export const emptySizeAction = createAction('material/REMOVE_SIZE_AUTOCOMPLETE');
export const setPercentAction = createAction('material/SET_PERCENT');
export const emptyMaterialsAutocompleteAction = createAction('material/REMOVE_AUTOCOMPLETE');
export const emptyMaterialsQtyAutocompleteAction = createAction('material/REMOVE_AUTOCOMPLETE_QTY');

export const findSizeAction: any = createAction(
  'material/FIND_SIZE_EXIST',
  async (data: any) => (): Promise<void> => {
    return axios.post(`/material/findBySize`, { searchName: data }, {}).then(async (res) => {
      return res.data.items;
    });
  }
);

export const findPercentAction: any = createAction(
  'material/FIND_PERCENT_EXIST',
  async (data: any) => (): Promise<void> => {
    return axios.post(`/material/findPercent`, { searchId: data }, {}).then(async (res) => {
      return res.data.percent;
    });
  }
);

export const findMaterialAction: any = createAction(
  'clinic/FIND_MATERIAL_EXIST',
  async (data: any) => (): Promise<void> => {
    return axios.post(`/material/findMaterial`, { searchName: data }, {}).then(async (res) => {
      return res.data.items;
    });
  }
);

export const findServiceMaterialCalcAction: any = createAction(
  'clinic/FIND_MATERIAL_INVOCIE_ACTION',
  async (data: any) => (): Promise<any> => {
    return axios.post(`/material/findMaterial`, { searchName: data }, {}).then(async (res) => {
      return res.data.items;
    });
  }
);
