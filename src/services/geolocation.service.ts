/**
 * @module services
 */
import {inject, Injectable} from '@angular/core';
import {Observable, of} from 'rxjs';
import {map, switchMap} from 'rxjs/operators';
import {catchError} from 'rxjs/operators';
import {backend} from './backend.service';
import {configurationService} from './configuration.service';

/**
 * how long the device is given to find its position before the lookup gives up
 */
const POSITION_TIMEOUT = 15000;

/**
 * the route the backend resolves a pair of coordinates into an address on, with the google key the system is configured with
 */
const REVERSE_GEOCODE_ROUTE = 'channels/google/geocode/reverse';

/**
 * the route the backend routes a drive between two points on
 */
const ROUTE_DISTANCE_ROUTE = 'channels/google/route/distance';

/**
 * where the device currently is, once it has been resolved: the address and the coordinates it was read from
 */
export interface ResolvedLocationI {
    address: string;
    latitude: number;
    longitude: number;
}

/**
 * answers where the user currently is: the position of the device, and the address it lies at
 */
@Injectable({
    providedIn: 'root'
})
export class geolocation {

    private backend = inject(backend);
    private configuration = inject(configurationService);

    /**
     * true while the browser offers a position at all - it does so only on a secure origin, which localhost counts as
     */
    public get isAvailable(): boolean {
        return !!navigator.geolocation;
    }

    /**
     * true while the backend can turn coordinates into an address, which it can only do with a google key configured
     */
    public get canResolveAddress(): boolean {
        return !!this.configuration.getCapabilityConfig('google_api')?.geocoding;
    }

    /**
     * true while a lookup can be offered at all: the browser has to hand over a position and the backend has to be able to resolve it
     */
    public get canLocate(): boolean {
        return this.isAvailable && this.canResolveAddress;
    }

    /**
     * true while the backend can route a drive between two points, which it can only do with a google key configured
     */
    public get canRoute(): boolean {
        return !!this.configuration.getCapabilityConfig('google_api')?.routing;
    }

    /**
     * the distance a vehicle covers driving between two points, in metres. 0 where no way could be
     * routed between them, which is an ordinary outcome rather than an error to report
     * @param fromLatitude
     * @param fromLongitude
     * @param toLatitude
     * @param toLongitude
     */
    public routeDistance(fromLatitude: number, fromLongitude: number, toLatitude: number, toLongitude: number): Observable<number> {
        return this.backend.getRequest(ROUTE_DISTANCE_ROUTE, {
            from_latitude: fromLatitude,
            from_longitude: fromLongitude,
            to_latitude: toLatitude,
            to_longitude: toLongitude
        }).pipe(
            map(response => Number(response?.distance) || 0),
            catchError(() => of(0))
        );
    }

    /**
     * where the device currently is, undefined when it cannot be established - a refused permission or a
     * device without a fix. The coordinates come back even where the address does not, so a caller can
     * record the position of a record that no address could be resolved for
     */
    public currentLocation(): Observable<ResolvedLocationI> {
        return this.currentPosition().pipe(
            switchMap(position => !position
                ? of(undefined)
                : this.addressOf(position.coords.latitude, position.coords.longitude).pipe(
                    map(address => ({address, latitude: position.coords.latitude, longitude: position.coords.longitude}))
                )
            )
        );
    }

    /**
     * the address a pair of coordinates lies at, resolved by the backend
     * @param latitude
     * @param longitude
     */
    public addressOf(latitude: number, longitude: number): Observable<string> {
        return this.backend.getRequest(REVERSE_GEOCODE_ROUTE, {latitude, longitude}).pipe(
            map(response => (response?.address as string) ?? ''),
            catchError(() => of(''))
        );
    }

    /**
     * the position of the device, undefined when the browser offers none, the user refuses it or it takes too long
     */
    public currentPosition(): Observable<GeolocationPosition> {
        if (!this.isAvailable) return of(undefined);

        return new Observable<GeolocationPosition>(subscriber => {
            navigator.geolocation.getCurrentPosition(
                position => {
                    subscriber.next(position);
                    subscriber.complete();
                },
                () => {
                    subscriber.next(undefined);
                    subscriber.complete();
                },
                {enableHighAccuracy: true, timeout: POSITION_TIMEOUT, maximumAge: 0}
            );
        });
    }
}
