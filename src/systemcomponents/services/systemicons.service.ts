import {inject, Injectable} from '@angular/core';
import {HttpClient} from '@angular/common/http';
import {map, shareReplay} from 'rxjs/operators';
import {Observable} from 'rxjs';

/**
 * the categories of icons the slds ships, each of them rendered from its own sprite
 */
export type SystemIconCategory = 'utility' | 'doctype' | 'standard' | 'custom' | 'action';

/**
 * the categories that can be picked from, in the order they are offered
 */
export const SYSTEM_ICON_CATEGORIES: SystemIconCategory[] = ['utility', 'doctype', 'standard', 'custom', 'action'];

/**
 * matches the id of a symbol in an svg sprite
 */
const SYMBOL_ID_REGEX = /<symbol[^>]+id="([^"]+)"/g;

/**
 * serves the names of the icons available in the slds sprites
 */
@Injectable({providedIn: 'root'})
export class SystemIconsService {

    /**
     * the http client the sprites are read with
     */
    private http = inject(HttpClient);

    /**
     * the names per category, every sprite is read once and shared with all consumers
     */
    private icons$: {[category: string]: Observable<string[]>} = {};

    /**
     * the sorted names of all icons of a category
     * @param category
     */
    public getIcons(category: SystemIconCategory = 'utility'): Observable<string[]> {

        if (!this.icons$[category]) {
            this.icons$[category] = this.http.get(this.getSpriteUrl(category), {responseType: 'text'}).pipe(
                map(sprite => this.extractIconNames(sprite)),
                shareReplay(1)
            );
        }

        return this.icons$[category];
    }

    /**
     * the url of the sprite of a category
     * @param category
     */
    private getSpriteUrl(category: SystemIconCategory): string {
        return `./vendor/sldassets/icons/${category}-sprite/svg/symbols.svg`;
    }

    /**
     * reads the symbol ids from an svg sprite
     * @param sprite
     */
    private extractIconNames(sprite: string): string[] {

        const names: string[] = [];
        let match: RegExpExecArray;

        while ((match = SYMBOL_ID_REGEX.exec(sprite)) !== null) {
            names.push(match[1]);
        }

        SYMBOL_ID_REGEX.lastIndex = 0;

        return names.sort();
    }
}
