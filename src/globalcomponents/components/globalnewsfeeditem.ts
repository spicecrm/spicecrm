/**
 * @module GlobalComponents
 */
import {Component, Input, OnInit, ChangeDetectionStrategy} from '@angular/core';

/**
* @ignore
*/
declare var moment: any;

@Component({
    selector: 'global-newsfeed-item',
    templateUrl: '../templates/globalnewsfeeditem.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GlobalNewsFeedItem {

    @Input()public item: any = {};

   public getDate() {
        return moment(this.item.date).fromNow();
    }

   public getExcerpt() {
        return this.item.excerpt.rendered.replace('<a', '<a target="_blank"');
    }

}
