import {ChangeDetectionStrategy, ChangeDetectorRef, Component, inject, OnInit} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {of} from 'rxjs';
import {catchError} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {relatedmodels} from '../../../services/relatedmodels.service';
import {SpiceSecretsCreateModal} from './spicesecretscreatemodal';
import {SpiceSecretsListBase} from './spicesecretslistbase';

/**
 * related-panel listing the secrets attached to the current record, with a per-item passkey-gated reveal
 */
@Component({
    templateUrl: '../templates/spicesecretspanel.html',
    providers: [relatedmodels],
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false,
})
export class SpiceSecretsPanel extends SpiceSecretsListBase implements OnInit {
    /**
     * the current record this panel is shown on, used to load its related secrets
     */
    public model = inject(model);
    /**
     * fetches and holds the related secrets list for the current record
     */
    public relatedModels = inject(relatedmodels);

    /**
     * forces a change-detection check after the model finishes loading
     */
    private cdRef = inject(ChangeDetectorRef);

    /**
     * loads the related secrets and re-checks the view once the record finished loading
     */
    public ngOnInit(): void {
        this.loadSecrets();
        this.model.loaded$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.cdRef.markForCheck());
    }

    /**
     * true if the current user has view access to the Secrets module for this record
     */
    get aclView(): boolean {
        return !this.model.isNew && (this.metadata.checkModuleAcl('Secrets', 'listrelated') || this.metadata.checkModuleAcl('Secrets', 'list'));
    }

    /**
     * load the related secrets list - name/username only, never ciphertext; forceResolveLinks brings
     * each secret's own default-loaded "users" relationship data along, which is enough to work out
     * whether the current user holds a decrypt grant without any extra call
     */
    public loadSecrets(): void {
        this.relatedModels.id = this.model.id;
        this.relatedModels.module = this.model.module;
        this.relatedModels.relatedModule = 'Secrets';
        this.relatedModels.forceResolveLinks = true;
        this.isLoading.set(true);
        this.relatedModels.getData().pipe(
            catchError(() => {
                this.isLoading.set(false);
                return of(null);
            })
        ).subscribe(() => {
            this.isLoading.set(false);
            this.items.set(this.relatedModels.items);
        });
    }

    /**
     * open the create-secret modal and append the created record to the list on success
     */
    public openCreateModal(): void {
        this.modal.openStaticModal(SpiceSecretsCreateModal, true, this.injector).subscribe(ref => {
            ref.instance.parentId = this.model.id;
            ref.instance.parentType = this.model.module;
            ref.instance.userLookupFilter = this.userLookupFilter();
            ref.instance.response.subscribe(created => {
                if (created) {
                    this.items.update(items => [...items, created]);
                }
            });
        });
    }
}
