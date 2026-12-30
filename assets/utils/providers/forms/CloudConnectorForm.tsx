import React from 'react'
import {Form, Input} from 'antd'
import {ConnectorProvider} from '../../api/connectors'
import type {FormInstance} from 'antd'

export default function CloudConnectorForm({form}: {form: FormInstance}) {
    const tencent = form.getFieldValue('provider') === ConnectorProvider.腾讯云
    const rules = [{required: true, whitespace: true, message: '请填写此项'}]
    return (
        <>
            <Form.Item label={tencent ? 'SecretId' : 'AccessKey ID'} name={['authData', 'accessKeyId']} rules={rules}>
                <Input.Password autoComplete='off'/>
            </Form.Item>
            <Form.Item label={tencent ? 'SecretKey' : 'AccessKey Secret'} name={['authData', 'accessKeySecret']} rules={rules}>
                <Input.Password autoComplete='new-password'/>
            </Form.Item>
            <Form.Item label='注册信息模板 ID' name={['authData', 'templateId']} extra='仅查询可注册性时可留空。自动购买需要已审核的注册信息模板。'>
                <Input autoComplete='off'/>
            </Form.Item>
        </>
    )
}
