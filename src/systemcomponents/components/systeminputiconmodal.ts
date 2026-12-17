/**
 * @module SystemComponents
 */
import {ChangeDetectionStrategy, Component, computed, inject, output, signal} from '@angular/core';
import {toObservable, toSignal} from '@angular/core/rxjs-interop';
import {switchMap} from 'rxjs/operators';
import {SYSTEM_ICON_CATEGORIES, SystemIconCategory, SystemIconsService} from '../services/systemicons.service';

/**
 * renders all icons of an slds sprite to pick one of them
 */
@Component({
    selector: 'system-input-icon-modal',
    templateUrl: '../templates/systeminputiconmodal.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SystemInputIconModal {

    /**
     * emits the picked icon as sprite:icon
     */
    public response = output<string>();

    /**
     * the sprite the icons are rendered from, set by the component opening the modal
     */
    public category = signal<SystemIconCategory>('utility');

    /**
     * the name of the currently selected icon, set by the component opening the modal
     */
    public selectedIcon = signal<string>(undefined);

    /**
     * reference to the modal wrapper, set by the modal service, enables destroying the modal
     */
    public self: any;

    /**
     * the sprites that can be picked
     */
    public readonly categories = SYSTEM_ICON_CATEGORIES;

    /**
     * the term the icon names are filtered by
     */
    public searchTerm = signal('');

    /**
     * serves the icon names of the sprite
     */
    private iconsService = inject(SystemIconsService);

    /**
     * the names of all icons of the sprite
     */
    private icons = toSignal(
        toObservable(this.category).pipe(switchMap(category => this.iconsService.getIcons(category))),
        {initialValue: []}
    );

    /**
     * the icons matching the search term
     */
    public foundIcons = computed(() => {
        const searchTerm = this.searchTerm().toLowerCase();
        return this.icons().filter(icon => !searchTerm || icon.includes(searchTerm));
    });

    /**
     * takes the sprite the icons are rendered from
     * @param category
     */
    public setCategory(category: SystemIconCategory): void {
        this.category.set(category);
    }

    /**
     * emits the picked icon as sprite:icon and closes the modal
     * @param icon
     */
    public selectIcon(icon: string): void {
        this.response.emit(`${this.category()}:${icon}`);
        this.close();
    }

    /**
     * closes the modal without picking an icon
     */
    public close(): void {
        this.self.destroy();
    }
}
