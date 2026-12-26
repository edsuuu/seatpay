import auth from '../screens/auth.json' with { type: 'json' };
import cashier from '../screens/cashier.json' with { type: 'json' };
import floor from '../screens/floor.json' with { type: 'json' };
import guest from '../screens/guest.json' with { type: 'json' };
import manage from '../screens/manage.json' with { type: 'json' };
import simulator from '../screens/simulator.json' with { type: 'json' };
import site from '../screens/site.json' with { type: 'json' };
import station from '../screens/station.json' with { type: 'json' };
import type { Screen } from './stage';

export const groups: Record<string, Screen[]> = { guest, auth, simulator, station, floor, cashier, manage, site };
