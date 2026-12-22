ConfigurationRegistry::loadFrom('{serializedConfiguration}');

if ('{sourceMapFile}' !== '') {
    SourceMapper::loadFrom('{sourceMapFile}', ConfigurationRegistry::get()->source());
}
