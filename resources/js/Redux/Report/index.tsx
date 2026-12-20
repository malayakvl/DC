import { handleActions } from 'redux-actions';
import { generateBalanceReportAction, emptyBalanceReportAction } from './actions';

const initialState = {
  reportResults: [],
};

const ACTION_HANDLERS = {
  [generateBalanceReportAction]: {
    next: (state: any, action: any) => ({
      ...state,
      reportResults: action.payload,
    }),
  },
  [emptyBalanceReportAction]: {
    next: (state: any) => ({
      ...state,
      reportResults: [],
    }),
  },
};

export { generateBalanceReportAction, emptyBalanceReportAction };

export default handleActions(ACTION_HANDLERS, initialState);
