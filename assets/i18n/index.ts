import {addLocale, useLocale} from 'ttag'

declare const WATCHDOG_ZH: Parameters<typeof addLocale>[1]

addLocale('zh', WATCHDOG_ZH)
useLocale('zh')

export const regionNames = new Intl.DisplayNames(['zh-CN'], {type: 'region'})
