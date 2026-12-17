import {NgModule} from '@angular/core';
import {BrowserModule} from '@angular/platform-browser';
import {FormsModule} from '@angular/forms';

import {SystemComponents} from '../../systemcomponents/systemcomponents';
import {GlobalComponents} from '../../globalcomponents/globalcomponents';
import {ObjectComponents} from '../../objectcomponents/objectcomponents';
import {ObjectFields} from '../../objectfields/objectfields';
import {DirectivesModule} from '../../directives/directives';

import {SpiceSecretsPanel} from './components/spicesecretspanel';
import {SpiceSecretsCreateModal} from './components/spicesecretscreatemodal';
import {SpiceSecretsShareModal} from './components/spicesecretssharemodal';
import {SpiceSecretsDashlet} from './components/spicesecretsdashlet';

@NgModule({
    imports: [
        BrowserModule,
        FormsModule,
        SystemComponents,
        GlobalComponents,
        ObjectComponents,
        ObjectFields,
        DirectivesModule,
    ],
    declarations: [
        SpiceSecretsPanel,
        SpiceSecretsCreateModal,
        SpiceSecretsShareModal,
        SpiceSecretsDashlet,
    ],
})
export class ModuleSpiceSecrets {
}
