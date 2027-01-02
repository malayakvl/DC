import { handleActions } from 'redux-actions';
// import { addUploadedFile } from "@/Redux/Clinic/actions.tsx";
import {
  addUploadedFile,
  emptyUserAutocompleteAction,
  emptyProducersAutocompleteAction,
  emptyMaterialsAutocompleteAction,
  findUserByEmailAction,
  findProducersAction,
  findMaterialAction,
} from './actions';

const initialState = {
  appLng: 'uk',
  uploadedFiles: [],
  searchItems: [],
};

// ------------------------------------
// Action Handlers
// ------------------------------------
const ACTION_HANDLERS = {
  [addUploadedFile.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      uploadedFiles: [...state.uploadedFiles, action.payload],
    }),
  },
  [findUserByEmailAction.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      searchItems: action.payload,
    }),
  },
  [findProducersAction.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      searchItems: action.payload,
    }),
  },
  [findMaterialAction.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      searchItems: action.payload,
    }),
  },
  [emptyUserAutocompleteAction.toString()]: {
    next: (state: any) => ({
      ...state,
      searchItems: [],
    }),
  },
  [emptyProducersAutocompleteAction.toString()]: {
    next: (state: any) => ({
      ...state,
      searchItems: [],
    }),
  },
  [emptyMaterialsAutocompleteAction.toString()]: {
    next: (state: any) => ({
      ...state,
      searchItems: [],
    }),
  },
};

export {
  addUploadedFile,
  findUserByEmailAction,
  findProducersAction,
  emptyUserAutocompleteAction,
  emptyProducersAutocompleteAction,
  emptyMaterialsAutocompleteAction,
};

export default handleActions(ACTION_HANDLERS, initialState);
