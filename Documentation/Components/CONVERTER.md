Converter
=========

A converter transforms the incoming array into something that can be persisted, e.g. a Domain object, a stream or an array.
Custom converters can be used. 

Any converter must implement the *ConverterInterface*.

For configuration details see:
 * [ArrayToDomainObject](Converters/ArrayToDomainObject.md)
 * ArrayToXMLStream

### ArrayToXMLStream: CDATA sections

Values of fields with `@cdata` are written into a CDATA section. The end
marker `]]>` in a value is split into two sections (`]]]]><![CDATA[>`), so a
value cannot end the section. The value read from the XML does not change.
