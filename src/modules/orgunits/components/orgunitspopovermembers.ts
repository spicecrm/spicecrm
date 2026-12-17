/**
 * @module ModuleOrgunits
 */
import {Component, DestroyRef, inject, OnInit, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {of} from 'rxjs';
import {catchError} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {backend} from '../../../services/backend.service';
import {OrgUnitMemberI} from '../interfaces/orgunits.interfaces';

/**
 * lists the employees holding a position of the org unit today with their position, heads first, for the popover of the unit
 */
@Component({
    selector: 'orgunits-popover-members',
    templateUrl: '../templates/orgunitspopovermembers.html',
    standalone: false
})
export class OrgunitsPopoverMembers implements OnInit {

    /**
     * the org unit the popover shows
     */
    private model: model = inject(model);

    /**
     * loads the employees of the unit
     */
    private backend: backend = inject(backend);

    /**
     * the destroy reference, ends the request when the popover closes
     */
    private destroyRef: DestroyRef = inject(DestroyRef);

    /**
     * the employees of the unit with their positions
     */
    public members: WritableSignal<OrgUnitMemberI[]> = signal<OrgUnitMemberI[]>([]);

    /**
     * true while the employees are loading
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * loads the employees of the unit
     */
    public ngOnInit(): void {
        this.backend.getRequest(`module/OrgUnits/${this.model.id}/members`).pipe(
            catchError(() => of([])),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe((members: OrgUnitMemberI[]) => {
            this.members.set(members ?? []);
            this.isLoading.set(false);
        });
    }
}
