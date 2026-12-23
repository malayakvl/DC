import { handleActions } from 'redux-actions';
import {
  findSizeAction,
  findPercentAction,
  findMaterialAction,
  setPercentAction,
  emptySizeAction,
  emptyMaterialsAutocompleteAction,
  findServiceMaterialCalcAction,
} from './actions';

const initialState = {
  searchSizeItems: [],
  searchResultMaterials: [],
  searchItems: [],
  categoryPercent: 0,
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
  findMaterialAction,
  emptyMaterialsAutocompleteAction,
  findServiceMaterialCalcAction,
};

export default handleActions(ACTION_HANDLERS, initialState);
