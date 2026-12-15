Converter
=========

A converter transforms the incoming array into something that can be persisted, e.g. a Domain object, a stream or an array.
Custom converters can be used. 

Any converter must implement the *ConverterInterface*.

For configuration details see:
 * [ArrayToDomainObject](Converters/ArrayToDomainObject.md)
 * ArrayToXMLStream

### ArrayToXMLStream: CDATA sections

A field with `@value` and `@cdata` is written as CDATA section. Each `]]>` in
the value is split into two sections (`]]]]><![CDATA[>`), so the value cannot
end the section; the text of the element stays the same.
