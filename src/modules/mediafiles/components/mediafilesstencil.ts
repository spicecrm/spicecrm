/**
 * @module ObjectComponents
 */
import {
  Component,
  ChangeDetectionStrategy
} from '@angular/core';

/**
 * renders a tile stencil for a media file
 */
@Component({
    selector: 'media-files-stencil',
    templateUrl: '../templates/mediafilesstencil.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class MediaFilesStencil {

}
