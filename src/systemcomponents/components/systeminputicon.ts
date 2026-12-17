/**
 * @module SystemComponents
 */
import {ChangeDetectionStrategy, Component, computed, inject, Injector, input, linkedSignal, signal} from '@angular/core';
import {toObservable, toSignal} from '@angular/core/rxjs-interop';
import {switchMap} from 'rxjs/operators';
import {ngModelProvider, SystemInputGeneric} from './systeminputgeneric';
import {SYSTEM_ICON_CATEGORIES, SystemIconCategory, SystemIconsService} from '../services/systemicons.service';
import {SystemInputIconModal} from './systeminputiconmodal';
import {modal} from '../../services/modal.service';

/**
 * the number of icons rendered in the dropdown, the search narrows the list down to them
 */
const MAX_RENDERED_ICONS = 50;

/**
 * ngModel two way binding component - picks an icon from a searchable dropdown, the sprite is picked next to it and the value is set as sprite:icon
 */
@Component({
    selector: 'system-input-icon',
    templateUrl: '../templates/systeminputicon.html',
    providers: [ngModelProvider(SystemInputIcon)],
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SystemInputIcon extends SystemInputGeneric<string> {

    /**
     * the sprite the icons are picked from as long as no other one is picked next to them
     */
    public category = input<SystemIconCategory>('utility');

    /**
     * hides the sprite picker next to the field, the sprite can then only be changed in the modal listing all icons
     */
    public hideSprite = input<boolean>(false);

    /**
     * the sprites that can be picked
     */
    public readonly categories = SYSTEM_ICON_CATEGORIES;

    /**
     * serves the icon names of a sprite
     */
    private iconsService = inject(SystemIconsService);

    /**
     * opens the modal listing all icons
     */
    private modal = inject(modal);

    /**
     * the injector the modal is created with
     */
    private injector = inject(Injector);

    /**
     * the sprite the icons are picked from, taken from the value and reset whenever the value changes
     */
    public selectedCategory = linkedSignal<SystemIconCategory>(() => {
        const category = this.value()?.split(':')[0] as SystemIconCategory;
        return SYSTEM_ICON_CATEGORIES.includes(category) ? category : this.category();
    });

    /**
     * true while the dropdown is open
     */
    public isOpen = signal(false);

    /**
     * the term the icon names are filtered by
     */
    public searchTerm = signal('');

    /**
     * the names of all icons of the picked sprite
     */
    private icons = toSignal(
        toObservable(this.selectedCategory).pipe(switchMap(category => this.iconsService.getIcons(category))),
        {initialValue: []}
    );

    /**
     * the name of the selected icon without its sprite
     */
    public selectedIcon = computed(() => this.value()?.split(':').pop());

    /**
     * the name of the selected icon, replaced by the search term while the dropdown is open
     */
    public displayValue = computed(() => this.isOpen() ? this.searchTerm() : this.selectedIcon() ?? '');

    /**
     * all icons matching the search term
     */
    private matchingIcons = computed(() => {
        const searchTerm = this.searchTerm().toLowerCase();
        return this.icons().filter(icon => !searchTerm || icon.includes(searchTerm));
    });

    /**
     * the icons rendered in the dropdown, capped to keep it responsive
     */
    public foundIcons = computed(() => this.matchingIcons().slice(0, MAX_RENDERED_ICONS));

    /**
     * the number of matching icons not rendered in the dropdown
     */
    public hiddenIconsCount = computed(() => Math.max(0, this.matchingIcons().length - MAX_RENDERED_ICONS));

    /**
     * takes the sprite the icons are picked from
     * @param category
     */
    public setCategory(category: SystemIconCategory): void {
        this.selectedCategory.set(category);
    }

    /**
     * opens the dropdown, the input takes the search term as long as it is open
     */
    public open(): void {
        if (this.disabled()) return;
        this.searchTerm.set('');
        this.isOpen.set(true);
    }

    /**
     * closes the dropdown and resets the search
     */
    public close(): void {
        this.isOpen.set(false);
        this.searchTerm.set('');
        this.onTouched();
    }

    /**
     * takes the picked icon as sprite:icon and closes the dropdown
     * @param icon
     */
    public selectIcon(icon: string): void {
        this.setValue(`${this.selectedCategory()}:${icon}`);
        this.close();
    }

    /**
     * opens the modal listing all icons and takes the sprite:icon picked in it, the sprite it was picked from included
     */
    public openIconModal(): void {
        this.close();
        this.modal.openStaticModal(SystemInputIconModal, true, this.injector).subscribe(modalRef => {
            modalRef.instance.category.set(this.selectedCategory());
            modalRef.instance.selectedIcon.set(this.selectedIcon());
            modalRef.instance.response.subscribe(icon => this.setValue(icon));
        });
    }

    /**
     * removes the selected icon
     */
    public clear(): void {
        this.setValue(undefined);
    }
}
