/**
 * @module services
 */
import {inject, Injectable} from '@angular/core';
import {Observable, of} from 'rxjs';
import {finalize, map, shareReplay, tap} from 'rxjs/operators';
import {backend} from './backend.service';
import {configurationService} from './configuration.service';
import {MailboxSettingsI} from './interfaces.service';

/**
 * reads the settings of the outbound mailboxes an email can be sent from
 */
@Injectable({
    providedIn: 'root'
})
export class EmailMailboxesService {

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * holds the outbound mailboxes once the mailbox field loaded them
     */
    private configuration = inject(configurationService);

    /**
     * the outbound mailboxes while they are requested, so parallel callers share one request
     */
    private outboundMailboxesRequest$: Observable<MailboxSettingsI[]>;

    /**
     * the settings of an outbound mailbox, from the mailboxes cached in the frontend store, loaded once when the cache has none or lacks the addresses
     * @param mailboxId
     */
    public getMailboxSettings(mailboxId: string): Observable<MailboxSettingsI | undefined> {
        if (!mailboxId) return of(undefined);

        return this.getOutboundMailboxes().pipe(
            map(mailboxes => mailboxes.find(mailbox => mailbox.value == mailboxId))
        );
    }

    /**
     * the outbound mailboxes from the frontend store, loaded from the backend and stored there when missing or cached without the addresses
     */
    private getOutboundMailboxes(): Observable<MailboxSettingsI[]> {
        const cached: MailboxSettingsI[] | false = this.configuration.getData('mailboxesoutbound');
        if (Array.isArray(cached) && cached.some(mailbox => !!mailbox.email_address)) return of(cached);

        this.outboundMailboxesRequest$ ??= this.backend.getRequest('module/Mailboxes/scope', {scope: 'outbound'}).pipe(
            map((mailboxes: MailboxSettingsI[]) => Array.isArray(mailboxes) ? mailboxes.sort((a, b) => (a.display ?? '').localeCompare(b.display ?? '')) : []),
            tap(mailboxes => this.configuration.setData('mailboxesoutbound', mailboxes)),
            finalize(() => this.outboundMailboxesRequest$ = undefined),
            shareReplay(1)
        );
        return this.outboundMailboxesRequest$;
    }
}
