import { useState,useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {Button ,Panel, PanelBody, PanelRow,TextControl,CustomSelectControl,CheckboxControl} from '@wordpress/components';
import { getSettings,useSaveSettings,TEXTDOMAIN } from '../utils/utils';

const Dashboard = () => {
	const [settings, setSettings] = useState(window.postflowData.default_settings || {});
	const saveSettings = useSaveSettings();
	const options = [
		{
			key: 'seconds',
			name:"seconds",
		},
		{
			key: 'minutes',
			name:"minutes",
		},
		{
			key: 'hours',
			name:"hours",
		},
	];

	useEffect( () => {
		getSettings( (data) => {
			if (data) {
				setSettings(data);
			}
		});
    }, [] );

    return (
		<div className="postflow-dashboard">
			<Panel className='dashboard'>
				<PanelBody title={ __( 'Primary Settings', TEXTDOMAIN ) }>
					<PanelRow>
						<div>
							<h4>{__( 'Trigger Frequency', TEXTDOMAIN ) }</h4>
							<div className="form-row">
								<TextControl
									onChange={(number) => {setSettings({...settings, trigger: {...settings.trigger, value: number}})}}
									value={settings.trigger && settings.trigger.value ? settings.trigger.value : 1}
									type="number"
									hideLabelFromVision={true}
									__nextHasNoMarginBottom={true}
								/>
								<CustomSelectControl
									onChange={(unit) => {setSettings({...settings, trigger: {...settings.trigger, unit: unit}})}}
									options={options}
									hideLabelFromVision={true}
									value={(settings.trigger && settings.trigger.unit) ? options.find((item) => item.key ===settings.trigger.unit) : options[0]}
								/>
							</div>
							<div className="help-text">{__( 'Set the frequency of the trigger', TEXTDOMAIN )}</div>
						</div>
					</PanelRow>
					<PanelRow>
						<div className="form-row">
							<TextControl
								onChange={(text)=>{setSettings({...settings, publish_count: text})}}
								value={settings.publish_count || 1}
								label={__( 'Publish Count ', TEXTDOMAIN )}
								help={__( 'Set the number of items to be published at a time', TEXTDOMAIN )}
								type="number"
								min={1}
								__nextHasNoMarginBottom={true}
							/>
							<TextControl
								onChange={(text)=>{setSettings({...settings, max_count: text})}}
								value={settings.max_count || 10}
								label={__( 'Max count', TEXTDOMAIN )}
								help={__( 'Max number of items to be published daily,0 for no limit.', TEXTDOMAIN )}
								type="number"
								min={0}
								__nextHasNoMarginBottom={true}
							/>
						</div>
					</PanelRow>
					<PanelRow>
						<CheckboxControl
							__nextHasNoMarginBottom
							checked={settings.random_mode || false}
							help={__('Pick random items to publish,otherwise it will pick the oldest items first.',TEXTDOMAIN)}
							label="Random Publish?"
							onChange={(val) => {setSettings({...settings, random_mode: val})}}
							/>
					</PanelRow>
					<PanelRow>
						<CheckboxControl
							__nextHasNoMarginBottom
							checked={settings.recycle_mode || false}
							help={__('The oldest published items will be recycled ',TEXTDOMAIN)}
							label="Recycle Mode?"
							onChange={(val) => {setSettings({...settings, recycle_mode: val})}}
							/>
					</PanelRow>
				</PanelBody>
				<PanelBody
					title={ __( 'Schedule Settings', TEXTDOMAIN ) }
					initialOpen={ false }
				>
					<PanelRow>
						<div>how to select waiting items</div>
					</PanelRow>
				</PanelBody>
				<PanelBody
					title={ __( 'Target Settings', TEXTDOMAIN ) }
					initialOpen={ false }
				>
					<PanelRow>
						<div>how to select waiting items</div>
					</PanelRow>
				</PanelBody>
			</Panel>
			<Button
			  	onClick={() => saveSettings(settings)}
				variant="primary"
				className="app-save"
			>
				{ __( 'Save Settings', TEXTDOMAIN ) }
			</Button>
		</div>
     );
}

export default Dashboard;
