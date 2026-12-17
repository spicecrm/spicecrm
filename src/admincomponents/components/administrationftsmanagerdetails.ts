/**
 * @module AdminComponentsModule
 */
import {
  AfterViewInit,
  Component,
  Input,
  NgModule,
  ViewChild,
  ViewContainerRef,
  OnDestroy,
  ChangeDetectionStrategy
} from '@angular/core';
import {HttpClient, HttpHeaders, HttpResponse} from "@angular/common/http";

import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {backend} from '../../services/backend.service';
import {ftsconfiguration} from '../services/ftsconfiguration.service';


@Component({
    selector: 'administration-ftsmanager-details',
    templateUrl: '../templates/administrationftsmanagerdetails.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationFTSManagerDetails {

    constructor(public metadata: metadata, public language: language, public ftsconfiguration: ftsconfiguration) {

    }

}

