import { handleActions } from 'redux-actions';
import {
  findSizeAction,
  findPercentAction,
  generateStoreReportAction,
  findMaterialAction,
  setPercentAction,
  emptySizeAction,
  emptyMaterialsAutocompleteAction,
  emptyStoreReportAction,
  findServiceMaterialCalcAction,
} from './actions';

const initialState = {
  searchSizeItems: [],
  searchResultMaterials: [],
  searchItems: [],
  categoryPercent: 0,
  reportResults: {},
};

const ACTION_HANDLERS = {
  [findSizeAction.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      searchSizeItems: action.payload,
    }),
  },
  [emptySizeAction.toString()]: {
    next: (state: any) => ({
      ...state,
      searchSizeItems: [],
    }),
  },
  [findPercentAction.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      categoryPercent: action.payload,
    }),
  },
  [setPercentAction.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      categoryPercent: action.payload,
    }),
  },
  [generateStoreReportAction.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      reportResults: action.payload,
    }),
  },
  [emptyStoreReportAction.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      reportResults: action.payload || {},
    }),
  },
  [findMaterialAction.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      searchResultMaterials: action.payload,
    }),
  },
  [findServiceMaterialCalcAction.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      searchResultMaterials: action.payload,
    }),
  },
  [emptyMaterialsAutocompleteAction.toString()]: {
    next: (state: any) => ({
      ...state,
      searchResultMaterials: [],
    }),
  },
};

export {
  findSizeAction,
  emptySizeAction,
  findPercentAction,
  setPercentAction,
  generateStoreReportAction,
  findMaterialAction,
  emptyMaterialsAutocompleteAction,
  emptyStoreReportAction,
  findServiceMaterialCalcAction,
};

export default handleActions(ACTION_HANDLERS, initialState);
