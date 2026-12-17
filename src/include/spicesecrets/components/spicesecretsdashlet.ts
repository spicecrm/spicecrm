import {Component, computed, ElementRef, inject, OnInit, signal} from '@angular/core';
import {Router} from '@angular/router';
import {of} from 'rxjs';
import {catchError} from 'rxjs/operators';
import {SpiceSecretsListBase} from './spicesecretslistbase';
import {SecretCardI, SecretListItemI} from '../interfaces/spicesecrets.interfaces';

/**
 * dashboard dashlet showing the secrets the current user owns or was granted access to as searchable cards, with a passkey-gated reveal
 */
@Component({
    selector: 'spice-secrets-dashlet',
    templateUrl: '../templates/spicesecretsdashlet.html',
    host: {
        '[style.display]': '"block"',
        '[style.height]': '"100%"',
    },
    standalone: false,
})
export class SpiceSecretsDashlet extends SpiceSecretsListBase implements OnInit {
    /**
     * the dashlet title label, assigned by the dashboard container when it renders the dashlet
     */
    public dashletLabel: string;

    /**
     * the search term filtering the cards by name, username, related record or owner
     */
    public searchTerm = signal<string>('');

    /**
     * the cards of the secrets matching the search term
     */
    public cards = computed<SecretCardI[]>(() => {
        const searchTerm = this.searchTerm().toLowerCase();
        return this.items()
            .filter(secret => !searchTerm || this.matchesSearchTerm(secret, searchTerm))
            .map(secret => ({
                secret,
                isOwner: this.isOwner(secret),
                canDecrypt: this.canDecrypt(secret),
                grantCount: Object.keys(secret.users?.beans ?? {}).length,
                ownerName: secret.created_by_user?.full_name,
            }));
    });

    /**
     * the current width of the dashlet in pixels, independent of the screen width
     */
    public width = signal<number>(0);
    /**
     * how many card columns fit into the dashlet's own width - one per 320 pixels, at most three
     */
    public columns = computed<number>(() => Math.min(3, Math.max(1, Math.floor(this.width() / 320))));
    /**
     * the SLDS size class giving each card its share of the dashlet's width
     */
    public cardSizeClass = computed<string>(() => `slds-size_1-of-${this.columns()}`);

    /**
     * navigates to the record a secret is attached to
     */
    private router = inject(Router);
    /**
     * the dashlet's host element, observed for its width
     */
    private elementRef = inject<ElementRef<HTMLElement>>(ElementRef);

    /**
     * loads the secrets once the dashlet is rendered
     */
    public ngOnInit(): void {
        this.loadSecrets();
        this.observeWidth();
    }

    /**
     * keep width in sync with the dashlet's own size, stopping when the dashlet is destroyed
     */
    private observeWidth(): void {
        const resizeObserver = new ResizeObserver(entries => this.width.set(entries[0].contentRect.width));
        resizeObserver.observe(this.elementRef.nativeElement);
        this.destroyRef.onDestroy(() => resizeObserver.disconnect());
    }

    /**
     * load the secrets the current user owns or holds a decrypt grant for - never their ciphertext
     */
    public loadSecrets(): void {
        this.isLoading.set(true);
        this.backend.getRequest('secrets/accessible').pipe(
            catchError(error => {
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error', this.crypto.describeError(error));
                return of([]);
            })
        ).subscribe((secrets: SecretListItemI[]) => {
            this.items.set(secrets ?? []);
            this.isLoading.set(false);
        });
    }

    /**
     * open the record the secret is attached to
     * @param secret
     */
    public goToParent(secret: SecretListItemI): void {
        this.router.navigate(['/module', secret.parent_type, secret.parent_id]);
    }

    /**
     * true if the secret's name, username, related record or owner contains the lowercase search term
     * @param secret
     * @param searchTerm
     */
    private matchesSearchTerm(secret: SecretListItemI, searchTerm: string): boolean {
        return [secret.name, secret.username, secret.parent_name, secret.created_by_user?.full_name]
            .some(value => value?.toLowerCase().includes(searchTerm));
    }
}
