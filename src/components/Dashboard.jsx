import { useState,useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {Button ,Panel, PanelBody, PanelRow,TextControl,CustomSelectControl,CheckboxControl,SelectControl,Icon} from '@wordpress/components';
import { getSettings,useSaveSettings,TEXTDOMAIN } from '../utils/utils';
import { MultiSelectControl } from '@codeamp/block-components';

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
		{
			key: 'days',
			name:"days",
		}
	];

	useEffect( () => {
		getSettings( (data) => {
			if (data) {
				setSettings(data);
			}
		});
    }, [] );

	const scheduleOptions ={
		'type':{
			label: 'Type',
			options: [
				{ label: 'Disallow', value: false },
				{ label: 'Allow', value: true },
			],
		},
		'weekday':{
			label: 'Weekday',
			options: [
				{ label: 'All Weekday', value: 0 },
				{ label: 'Monday', value: 1 },
				{ label: 'Tuesday', value: 2 },
				{ label: 'Wednesday', value: 3 },
				{ label: 'Thursday', value: 4 },
				{ label: 'Friday', value: 5 },
				{ label: 'Saturday', value: 6 },
				{ label: 'Sunday', value: 7 },
			],
		},
		'timefrom':{
			label: 'Time From',
			type: 'time',
		},
		'timeto':{
			label: 'Time From',
			type: 'time',
		},
	}

	const [scheduleRow, setScheduleRow] = useState({
		type: false,
		weekday: 1,
		timefrom: '12:00',
		timeto: '13:59',
	});
	const addSchedule = () => {
		const newSchedule = [...settings.schedule, scheduleRow];
		setSettings({...settings, schedule: newSchedule});
		setScheduleRow({
			type: false,
			weekday: 1,
			timefrom: '12:00',
			timeto: '13:59',
		});
	}
	const removeSchedule = (index) => {
		console.log('removeSchedule', index);
		const newSchedule = [...settings.schedule];
		newSchedule.splice(index, 1);
		setSettings({...settings, schedule: newSchedule});
	}
	const displayScheduleRow = (row) => {
		const typeLabel=row.type ? scheduleOptions.type.options[1] : scheduleOptions.type.options[0];
		const weekdayLabel=scheduleOptions.weekday.options.find((item) => item.value === row.weekday);

		return sprintf('%s on %s when %s to %s', typeLabel.label,
			weekdayLabel.label,
			row.timefrom, row.timeto);
	}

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
							help={__('Pick random items to publish,otherwise it will pick the oldest items first',TEXTDOMAIN)}
							label="Random Publish?"
							onChange={(val) => {setSettings({...settings, random_mode: val})}}
							/>
					</PanelRow>
					<PanelRow>
						<CheckboxControl
							__nextHasNoMarginBottom
							checked={settings.restart_on_manual || false}
							help={__('Restart the schedule when a post is published manually or by other plugins',TEXTDOMAIN)}
							label="Restart Schedule?"
							onChange={(val) => {setSettings({...settings, restart_on_manual: val})
							}}
							/>
					</PanelRow>
					<PanelRow>
						<CheckboxControl
							__nextHasNoMarginBottom
							checked={settings.debug_mode || false}
							help={__('Enable debug mode to log more information.',TEXTDOMAIN)}
							label="Debug Mode?"
							onChange={(val) => {setSettings({...settings, debug_mode: val})}}
							/>
					</PanelRow>

					<PanelRow>
						<CheckboxControl
							__nextHasNoMarginBottom
							checked={settings.recycle.enable || false}
							help={__('The oldest published items will be recycled ',TEXTDOMAIN)}
							label="Recycle Mode?"
							onChange={(val) => {setSettings({...settings, recycle: {...settings.recycle, enable: val}});}}
							/>
					</PanelRow>
					{settings.recycle.enable && <div>
						<div className="form-row">
							<CheckboxControl
								__nextHasNoMarginBottom
								checked={settings.recycle.as_new || false}
								label={__( 'treat as NEW', TEXTDOMAIN )}
								help={__( 'It will be re-saved as "publish" to trigger any hooks if checked; otherwise, it will only update the item  published date to NOW.', TEXTDOMAIN )}
								onChange={(val) => {setSettings({...settings, recycle: {...settings.recycle, as_new: val}})}}
							/>
							<CheckboxControl
								__nextHasNoMarginBottom
								checked={settings.recycle.history_day || false}
								label={__( 'Only recycle items on this day in history', TEXTDOMAIN )}
								help={__( 'Recycle items from the same date last year', TEXTDOMAIN )}
								onChange={(val) => {setSettings({...settings, recycle: {...settings.recycle, history_day: val}})}}
							/>
						</div>
						{!settings.recycle.history_day &&<div>
							<h4>{__( 'Recycle Minimum Time Gap', TEXTDOMAIN ) }</h4>
							<div className="form-row">
								<TextControl
									value={settings.recycle.min_age.value || 0}
									type="number"
									hideLabelFromVision={true}
									__nextHasNoMarginBottom={true}
									onChange={(val) => {setSettings({...settings, recycle: {...settings.recycle, min_age: {...settings.recycle.min_age, value: val}}})}}
								/>
								<CustomSelectControl
									options={options}
									hideLabelFromVision={true}
									value={options.find((item) => item.key === settings.recycle.min_age.unit) || options[0]}
									onChange={(val) => {setSettings({...settings, recycle: {...settings.recycle, min_age: {...settings.recycle.min_age, unit: val.key}}})}}
								/>
							</div>
							<div className="help-text">{__( '0 for no limit.', TEXTDOMAIN )}</div>
						</div>}
					</div>}
				</PanelBody>
				<PanelBody
					title={ __( 'Schedule Settings', TEXTDOMAIN ) }
					initialOpen={ false }
				>
					<div>
						{settings.schedule.map((item,index) => (
							<div className={item.type ? "schedule-row allow-bg":"schedule-row disallow-bg"}>
								{displayScheduleRow(item)}
								<Button  onclick={() =>{removeSchedule(index)}} className="delete-icon" icon="trash" size='small'/>
							</div>
						))}
					</div>
					<PanelRow>
						<div className="form-row">
							<SelectControl
								label={scheduleOptions.type.label}
								onChange={(val) => {setScheduleRow({...scheduleRow, type: val})}}
								value={scheduleRow.type}
								options={scheduleOptions.type.options}
							/>
							<SelectControl
								label={scheduleOptions.weekday.label}
								onChange={(val) => {setScheduleRow({...scheduleRow, weekday: val})}}
								options={scheduleOptions.weekday.options}
							/>
							<TextControl
								label={scheduleOptions.timefrom.label}
								value={scheduleRow.timefrom}
								onChange={(val)=>{setScheduleRow({...scheduleRow, timefrom: val})}}
								type="time"
							/>
							<TextControl
								label={scheduleOptions.timeto.label}
								value={scheduleRow.timeto}
								onChange={(val)=>{setScheduleRow({...scheduleRow, timeto: val})}}
								type="time"
							/>
							<Button onClick={addSchedule} icon="plus" size="small" />
					</div>
					</PanelRow>
				</PanelBody>
				<PanelBody
					title={ __( 'Target Settings', TEXTDOMAIN ) }
					initialOpen={ false }
				>
					<PanelRow>
						<div className="form-row">
							<MultiSelectControl
								label={__( 'Publish Type', TEXTDOMAIN ) }
								value={ settings.publish_type || [] }
								options={ window.postflowData.publish_types || [] }
								onChange={ value => setSettings({ ...settings, publish_type: value }) }
							/>

							<MultiSelectControl
								label={__( 'Publish Status', TEXTDOMAIN ) }
								value={ settings.publish_status || [] }
								options={ window.postflowData.publish_status || [] }
								onChange={ value => setSettings({ ...settings, publish_status: value }) }
							/>
						</div>
					</PanelRow>
					<PanelRow>
						<div className="form-row">
							<MultiSelectControl
								label={__( 'Publish Category', TEXTDOMAIN ) }
								value={ settings.publish_cate || [] }
								options={ window.postflowData.publish_cates || [] }
								onChange={ value => setSettings({ ...settings, publish_cate: value }) }
							/>
							<MultiSelectControl
								label={__( 'Publish Author', TEXTDOMAIN ) }
								value={ settings.publish_author || [] }
								options={ window.postflowData.publish_authors || [] }
								onChange={ value => setSettings({ ...settings, publish_author: value }) }
							/>
						</div>
					</PanelRow>
					<div className="help-text">{__( 'Leave blank for no limit.', TEXTDOMAIN )}</div>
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
