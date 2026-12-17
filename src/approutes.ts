import {Routes} from "@angular/router";
import {GlobalLogin} from "./globalcomponents/components/globallogin";
import {SystemDynamicRouteInterceptor} from "./systemcomponents/components/systemdynamicrouteinterceptor";
import {loginCheck} from "./services/login.service";

/**
 * the routes for the main CRM bootstrap, shared with the gsuite and outlook bootstrap targets since their panes reuse this same login/catch-all routing
 */
export const appRoutes: Routes = [
    {path: "login", component: GlobalLogin},
    {path: "", redirectTo: "/module/Home", pathMatch: "full"},
    {path: '**', component: SystemDynamicRouteInterceptor, canActivate: [loginCheck]},
];
