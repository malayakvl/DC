import { handleActions } from 'redux-actions';
import { setInvoiceItems, setWarehouse, setInvoiceCurrency, setShowTableError } from './actions';

const initialState = {
  invoiceItems: [],
  storeFromId: '',
  curreny: '',
  showTableError: false,
};

// ------------------------------------
// Action Handlers
// ------------------------------------
const ACTION_HANDLERS = {
  [setInvoiceItems.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      invoiceItems: action.payload,
    }),
  },
  [setWarehouse.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      storeFromId: action.payload,
    }),
  },
  [setInvoiceCurrency.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      curreny: action.payload,
    }),
  },
  [setShowTableError.toString()]: {
    next: (state: any, action: any) => ({
      ...state,
      showTableError: action.payload,
    }),
  },
};

export { setInvoiceItems, setWarehouse, setInvoiceCurrency, setShowTableError };

export default handleActions(ACTION_HANDLERS, initialState);
