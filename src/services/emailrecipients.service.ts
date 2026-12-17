/**
 * @module services
 */
import {inject, Injectable} from '@angular/core';
import {Observable} from 'rxjs';
import {map} from 'rxjs/operators';
import {backend} from './backend.service';
import {EmailAddressRecordI} from './interfaces.service';

/**
 * validates, extracts and searches email addresses for the recipient inputs of an email
 */
@Injectable({
    providedIn: 'root'
})
export class EmailRecipientsService {

    /**
     * matches one email address
     */
    private static readonly EMAIL_ADDRESS_PATTERN = /(([^<>()\[\]\\.,;:\s@"]+(\.[^<>()\[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))/.source;

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * whether the text is exactly one valid email address
     * @param emailAddress
     */
    public isValidEmailAddress(emailAddress: string): boolean {
        return new RegExp('^' + EmailRecipientsService.EMAIL_ADDRESS_PATTERN + '$').test(String(emailAddress).toLowerCase());
    }

    /**
     * returns every email address found in the text, e.g. a pasted list
     * @param text
     */
    public extractEmailAddresses(text: string): string[] {
        return [...text.matchAll(new RegExp(EmailRecipientsService.EMAIL_ADDRESS_PATTERN, 'g'))].map(match => match[0].trim());
    }

    /**
     * searches the known email addresses for the term, each with the record it belongs to
     * @param term
     */
    public search(term: string): Observable<EmailAddressRecordI[]> {
        return this.backend.getRequest('module/EmailAddresses/search/' + term).pipe(
            map((results: EmailAddressRecordI[]) => results ?? [])
        );
    }

    /**
     * loads the email addresses of a record and its related records, e.g. the contacts of an account
     * @param module
     * @param id
     */
    public getRecordAddresses(module: string, id: string): Observable<EmailAddressRecordI[]> {
        return this.backend.getRequest(`module/EmailAddresses/${module}/${id}`).pipe(
            map((results: EmailAddressRecordI[]) => results ?? [])
        );
    }
}
